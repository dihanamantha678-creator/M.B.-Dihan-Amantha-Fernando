<?php

namespace App\Http\Controllers;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\Severity;
use App\Enums\TeamStatus;
use App\Events\IncidentReported;
use App\Http\Requests\Incidents\StoreIncidentRequest;
use App\Models\ActivityLog;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Support\Districts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Illuminate\View\View;

/** Disaster reports (C03): the report form (FR-10, FR-11), My reports (FR-13) and the report page. */
class IncidentController extends Controller
{
    /** My reports (FR-13): every report this user has sent, newest first. */
    public function index(Request $request): View
    {
        return view('incidents.index', [
            'reports' => $request->user()->reportedIncidents()->with('disasterType')->latest()->paginate(10),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Incident::class);

        return view('incidents.create', [
            'user' => $request->user(),
            'disasterTypes' => DisasterType::orderBy('name')->get(),
            'severities' => Severity::cases(),
            'districts' => Districts::names(),
        ]);
    }

    public function store(StoreIncidentRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validatedWithLocation(); // no GPS: the district centre is used

        $savedFiles = [];

        // One transaction: the report, its evidence rows and its first history rows are saved together, or not at all.
        try {
            $incident = DB::transaction(function () use ($request, $user, $data, &$savedFiles) {
                $incident = Incident::create([
                    'reported_by' => $user->id,
                    'disaster_type_id' => $data['disaster_type_id'],
                    'severity' => $data['severity'],
                    'description' => $data['description'],
                    'district' => $data['district'],
                    'latitude' => $data['latitude'],
                    'longitude' => $data['longitude'],
                    'location_note' => $data['location_note'] ?? null,
                    'location_source' => $request->locationSource(),
                    'location_accuracy_m' => $request->locationAccuracy(),
                    'status' => IncidentStatus::Reported,
                ]);

                // Evidence (FR-14). Remember each saved file, so it can be deleted if a later step fails.
                foreach ($request->file('media', []) as $file) {
                    $savedFiles[] = $incident->addEvidence($file, $user)->path;
                }

                // Every report starts as Reported, so its history always begins the same way (FR-16, FR-43).
                $incident->statusUpdates()->create([
                    'from_status' => null,
                    'to_status' => IncidentStatus::Reported,
                    'updated_by' => $user->id,
                ]);

                ActivityLog::record('incident.reported', "Reported {$incident->disasterType->name} {$incident->wherePhrase()}", $incident);

                // Reports from officers skip the verification queue (FR-18).
                if ($user->isOfficer()) {
                    $incident->verify($user, 'Verified automatically: reported by an officer.');
                }

                return $incident;
            });
        } catch (Throwable $e) {
            // The database rolled back, so remove the files too: no evidence without a report.
            Storage::disk('local')->delete($savedFiles);

            throw $e;
        }

        // A civilian report now waits in the queue: tell government officers live (Part 5).
        if ($incident->status === IncidentStatus::Reported) {
            IncidentReported::dispatch($incident);
        }

        $message = $incident->status === IncidentStatus::Reported
            ? 'Report sent. A government officer will check it soon, and you can follow its progress here.'
            : 'Report recorded. Reports from officers are verified automatically, so it is now Under Investigation.';

        return redirect()->route('incidents.show', $incident)->with('status', $message);
    }

    public function show(Request $request, Incident $incident): View
    {
        // Asks IncidentPolicy::view(): the reporter and officers only (NFR-07).
        Gate::authorize('view', $incident);

        $incident->load(['disasterType', 'reporter', 'verifier', 'statusUpdates.updater', 'media', 'departments', ...self::SHARE_DETAILS, ...self::TEAM_DETAILS]);

        // Opening the incident answers "it was shared with your department" (FR-64).
        $request->user()->unreadNotifications()
            ->where('type', 'shared')
            ->where('data->incident_id', $incident->id)
            ->update(['read_at' => now()]);

        if (Gate::allows('readThread', $incident)) {
            $incident->load(self::THREAD_DETAILS);

            // Opening the thread is reading its messages, so the bell stops counting them (FR-63).
            $request->user()->unreadNotifications()
                ->where('type', 'message')
                ->where('data->incident_id', $incident->id)
                ->update(['read_at' => now()]);
        }
        $place = $this->placeFor($request->user(), $incident);

        return view('incidents.show', [
            'incident' => $incident,
            // Possible duplicates, only needed when a government officer is deciding (FR-19).
            'duplicates' => Gate::allows('review', $incident) ? $incident->duplicateCandidates() : collect(),
            // The officer's own teams for the "Send a team" panel (FR-35).
            'teamsToSend' => Gate::allows('sendTeams', $incident) ? $this->teamsToSend($request->user(), $incident) : collect(),
            // The departments not on it yet, for the "Share with another department" panel (FR-64).
            'departmentsToShare' => Gate::allows('share', $incident) ? $incident->departmentsToShareWith() : collect(),
            // The evacuation route through the alert area, if there is one (FR-50). Only while the
            // incident is still going on: a way out is no help once it is closed or rejected.
            'nearestRoute' => $incident->status->isActive() ? $incident->nearestEvacuationRoute() : null,
            'back' => $place,
            // Read by layouts/app to mark the right navbar link.
            'navSection' => $place['nav'],
        ]);
    }

    /** What the "Response teams" list shows about each team sent. */
    private const TEAM_DETAILS = ['dispatches.responseTeam.department', 'dispatches.dispatcher'];

    /** What the "Sent to" line shows about each share: the department, and who shared it (FR-64). */
    private const SHARE_DETAILS = ['shares.department', 'shares.sharer.department'];

    /** What the message thread shows about each sender: their department or team (FR-60). */
    private const THREAD_DETAILS = ['messages.sender.department', 'messages.sender.responseTeam'];

    /**
     * The officer's department's teams for the "Send a team" panel (FR-35):
     * available teams first, nearest first; teams with no saved location after those;
     * busy teams last, shown but not choosable (FR-36).
     *
     * @return Collection<int, ResponseTeam>
     */
    private function teamsToSend(User $user, Incident $incident): Collection
    {
        return ResponseTeam::where('department_id', $user->department_id)
            ->withDistanceFrom((float) $incident->latitude, (float) $incident->longitude)
            ->with('currentDispatch')
            ->orderByRaw('status = ? DESC', [TeamStatus::Available->value])
            ->orderByRaw('distance_km IS NULL')
            ->orderBy('distance_km')
            ->get();
    }

    /**
     * Where this page belongs for the person looking at it: which navbar link
     * is marked and where the back link goes. The same incident is "one of my
     * reports" for the civilian who sent it and "one of our incidents" for a
     * department officer, so the URL alone can't decide.
     *
     * @return array{nav: string, url: string, label: string}
     */
    private function placeFor(User $user, Incident $incident): array
    {
        // A department officer, on an incident sent to their department: back to that tab of Incidents.
        if ($user->role === Role::DepartmentOfficer
            && $incident->departments->contains('id', $user->department_id)) {
            $tab = DepartmentIncidentController::tabFor($incident->status);

            return [
                'nav' => 'department',
                'url' => route('department.incidents.index', $tab === 'waiting' ? [] : ['show' => $tab]),
                'label' => 'Incidents',
            ];
        }

        // A government officer, on a report still waiting for a decision: back to the queue.
        if ($user->role === Role::GovernmentOfficer && $incident->status === IncidentStatus::Reported) {
            return ['nav' => 'verification', 'url' => route('verification.index'), 'label' => 'Verification'];
        }

        // The person who sent it.
        if ($incident->reporter()->is($user)) {
            return ['nav' => 'reports', 'url' => route('incidents.index'), 'label' => 'My reports'];
        }

        return ['nav' => 'dashboard', 'url' => route('dashboard'), 'label' => 'Dashboard'];
    }

    /**
     * The parts of the report page that change, for live updates (FR-44).
     * The browser asks for these when it hears "this report changed", with the
     * user's normal login, so the same IncidentPolicy rule protects them.
     */
    public function live(Request $request, Incident $incident): JsonResponse
    {
        Gate::authorize('view', $incident);

        $incident->load(['statusUpdates.updater', 'departments', ...self::SHARE_DETAILS, ...self::TEAM_DETAILS]);

        return response()->json([
            'status' => $incident->status->value,
            'label' => $incident->status->label(),
            'progress' => view('incidents.partials.progress', ['incident' => $incident])->render(),
            'history' => view('incidents.partials.history', ['incident' => $incident])->render(),
            'teams' => view('incidents.partials.teams', ['incident' => $incident])->render(),
            // The officers' panels, or nothing when this viewer may not use them (any more).
            'send' => Gate::allows('sendTeams', $incident)
                ? view('incidents.partials.send-teams', ['incident' => $incident, 'teamsToSend' => $this->teamsToSend($request->user(), $incident)])->render()
                : '',
            'stage' => Gate::allows('updateStage', $incident)
                ? view('incidents.partials.stage', ['incident' => $incident])->render()
                : '',
            'share' => Gate::allows('share', $incident)
                ? view('incidents.partials.share', ['incident' => $incident, 'departmentsToShare' => $incident->departmentsToShareWith()])->render()
                : '',
            // The thread (FR-63), or nothing for people who may not read it, such as the reporter.
            'messages' => Gate::allows('readThread', $incident)
                ? view('incidents.partials.messages', ['incident' => $incident->load(self::THREAD_DETAILS)])->render()
                : '',
            'reviewable' => Gate::allows('review', $incident),
            'message' => $this->liveMessage($incident, $request->user()),
        ]);
    }

    /** What the open page tells the viewer about the change, worded for the person who reported it. */
    private function liveMessage(Incident $incident, User $viewer): string
    {
        if (! $incident->reporter()->is($viewer)) {
            return "This report is now {$incident->status->label()}.";
        }

        return match ($incident->status) {
            IncidentStatus::UnderInvestigation => 'A government officer checked your report and verified it. It is now Under Investigation.',
            IncidentStatus::ResponseDispatched => 'Help is on the way: a response team has been sent.',
            IncidentStatus::AreaEvacuated => 'Update on your report: people have been moved away from the danger area.',
            IncidentStatus::UnderControl => 'Update on your report: the situation is now under control.',
            IncidentStatus::Rejected => 'A government officer checked your report and did not accept it. The reason is shown below.',
            IncidentStatus::Closed => 'Your report is closed: the situation is resolved.',
            default => "Your report is now {$incident->status->label()}.",
        };
    }
}
