<?php

namespace App\Http\Controllers;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Facility;
use App\Models\Incident;
use App\Models\ResponseTeam;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/** One dashboard address, a different page for each role (FR-05). */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return match ($user->role) {
            Role::Civilian => $this->civilian($user),
            Role::Responder => $this->responder($user),
            Role::DepartmentOfficer => $this->department($user),
            Role::GovernmentOfficer => $this->government($user),
            Role::Admin => $this->admin($user),
        };
    }

    private function civilian(User $user): View
    {
        $radiusKm = (float) config('dmeas.civilian_radius_km');
        $hasHome = $user->hasCoordinates();
        $lat = (float) $user->latitude;
        $lng = (float) $user->longitude;

        // Verified, still-active incidents near home, nearest first.
        // Unverified reports are left out, so one false report cannot raise the alarm.
        $nearby = $hasHome
            ? Incident::active()
                ->where('status', '!=', IncidentStatus::Reported)
                ->withinKm($lat, $lng, $radiusKm)
                ->withDistanceFrom($lat, $lng)
                ->with('disasterType')
                ->orderBy('distance_km')
                ->get()
            : collect();

        // The closest shelter or hospital, if there is one within reach of home.
        $closest = fn (Builder $places) => $hasHome
            ? $places->withinKm($lat, $lng, (float) config('dmeas.nearest_help_max_km'))
                ->withDistanceFrom($lat, $lng)
                ->orderBy('distance_km')
                ->first()
            : null;

        return view('dashboard.civilian', [
            'radiusKm' => $radiusKm,
            'helpMaxKm' => config('dmeas.nearest_help_max_km'),
            'hasHome' => $hasHome,
            'nearby' => $nearby,
            'nearestShelter' => $closest(Facility::shelters()),
            'nearestHospital' => $closest(Facility::hospitals()),
            'myReportsCount' => $user->reportedIncidents()->count(),
            'myOpenCount' => $user->reportedIncidents()->active()->count(),
            'recentReports' => $user->reportedIncidents()->with('disasterType')->latest()->take(5)->get(),
            'hotlines' => config('dmeas.hotlines'),
            // Alerts that arrived while this person was away (FR-27).
            'unreadAlerts' => $user->unreadNotifications()->where('type', 'alert')->count(),
            // The report button links to the form once C03 adds the incidents.create route.
            'canReport' => Route::has('incidents.create'),
        ]);
    }

    /** The responder's team, where it is sent now (FR-38) and its last few jobs. */
    private function responder(User $user): View
    {
        // A fresh query, not $user->responseTeam: the team's status changes while the responder works.
        $team = $user->responseTeam()->with(['department', 'members' => fn ($q) => $q->orderBy('name')])->first();

        return view('dashboard.responder', [
            ...$this->announcementsFor($user),
            'team' => $team,
            'ongoing' => $team
                ? $team->dispatches()->ongoing()->with(['incident.disasterType', 'dispatcher'])->latest('dispatched_at')->get()
                : collect(),
            'earlier' => $team
                ? $team->dispatches()->whereNotNull('completed_at')->with('incident.disasterType')->latest('completed_at')->take(5)->get()
                : collect(),
        ]);
    }

    private function department(User $user): View
    {
        $department = $user->department;
        $mine = fn () => $department ? Incident::forDepartment($department->id) : Incident::whereRaw('1 = 0');
        $responding = [IncidentStatus::ResponseDispatched, IncidentStatus::AreaEvacuated, IncidentStatus::UnderControl];

        $waitingCount = $mine()->where('status', IncidentStatus::UnderInvestigation)->count();
        $respondingCount = $mine()->whereIn('status', $responding)->count();

        return view('dashboard.department', [
            ...$this->announcementsFor($user),
            'department' => $department,
            'waitingCount' => $waitingCount,
            'respondingCount' => $respondingCount,
            // Most serious first, then the longest waiting (FR-34).
            'waiting' => $mine()->where('status', IncidentStatus::UnderInvestigation)
                ->with('disasterType')->orderByDesc('severity')->orderBy('verified_at')->take(5)->get(),
            'availableTeams' => $department?->responseTeams()->available()->count() ?? 0,
            'totalTeams' => $department?->responseTeams()->count() ?? 0,
            // Part 11: incidents sent to this department on each of the last 7 days, and the latest alerts.
            'week' => $this->lastSevenDays($mine()),
            // The ring in the top band: of the department's open incidents, how many have a team on them.
            'withTeam' => ['done' => $respondingCount, 'total' => $respondingCount + $waitingCount],
            'latestAlerts' => $this->latestAlertsFor($user),
        ]);
    }

    private function government(User $user): View
    {
        $thisMonth = Incident::where('created_at', '>=', now()->startOfMonth())->count();
        $waitingThisMonth = Incident::awaitingVerification()->where('created_at', '>=', now()->startOfMonth())->count();

        return view('dashboard.government', [
            ...$this->announcementsFor($user),
            'awaitingCount' => Incident::awaitingVerification()->count(),
            'awaiting' => Incident::awaitingVerification()->with(['disasterType', 'reporter'])->oldest()->take(5)->get(),
            'activeCount' => Incident::beingHandled()->count(),
            // Government officers may update any incident (FR-42): the most serious first.
            'handling' => Incident::beingHandled()->with('disasterType')
                ->orderByDesc('severity')->orderBy('verified_at')->take(8)->get(),
            'thisMonthCount' => $thisMonth,
            // Part 11: reports on each of the last 7 days, where the open incidents are, and the latest alerts.
            'week' => $this->lastSevenDays(Incident::query()),
            // The ring in the top band: of this month's reports, how many an officer has checked already.
            'checked' => ['done' => $thisMonth - $waitingThisMonth, 'total' => $thisMonth],
            'byStage' => $this->beingHandledByStage(),
            'latestAlerts' => $this->latestAlertsFor($user),
        ]);
    }

    private function admin(User $user): View
    {
        return view('dashboard.admin', [
            ...$this->announcementsFor($user),
            'usersByRole' => DB::table('users')->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role'),
            'departmentsCount' => Department::count(),
            'teamsCount' => ResponseTeam::count(),
            'recentLogs' => ActivityLog::with('user')->latest('created_at')->latest('activity_log_id')->take(6)->get(),
            // Part 11: open incidents and the reports of the last 7 days, so the admin sees the system is in use.
            'activeCount' => Incident::beingHandled()->count(),
            'week' => $this->lastSevenDays(Incident::query()),
            // The ring in the top band: how many response teams are free to be sent right now.
            'teamsFree' => ['done' => ResponseTeam::available()->count(), 'total' => ResponseTeam::count()],
        ]);
    }

    /**
     * The 3 latest announcements this person may see, and how many they have not opened yet
     * (FR-62). On every staff dashboard.
     *
     * @return array{announcements: Collection, newAnnouncements: int}
     */
    private function announcementsFor(User $user): array
    {
        return [
            'announcements' => Announcement::seenBy($user)
                ->withOpenedBy($user)
                ->with(['sender.department', 'sender.responseTeam', 'department'])
                ->latest()
                ->latest('announcement_id')
                ->take(3)
                ->get(),
            'newAnnouncements' => Announcement::seenBy($user)->newFor($user)->count(),
        ];
    }

    /**
     * How many incidents were reported on each of the last 7 days, today last (Part 11).
     * One query: the database counts by day, and the days with none are filled in with 0.
     *
     * @return Collection<int, array{date: Carbon, count: int, today: bool}>
     */
    private function lastSevenDays(Builder $incidents): Collection
    {
        $from = now()->subDays(6)->startOfDay();
        $counts = $incidents->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        return collect(range(0, 6))->map(function (int $i) use ($from, $counts) {
            $date = $from->copy()->addDays($i);

            return ['date' => $date, 'count' => (int) ($counts[$date->toDateString()] ?? 0), 'today' => $date->isToday()];
        });
    }

    /**
     * How many open incidents are at each stage, in the order of the stages (Part 11).
     *
     * @return Collection<int, array{label: string, count: int}>
     */
    private function beingHandledByStage(): Collection
    {
        $counts = Incident::beingHandled()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(IncidentStatus::beingHandledCases())
            ->map(fn (IncidentStatus $stage) => ['label' => $stage->label(), 'count' => (int) ($counts[$stage->value] ?? 0)]);
    }

    /** The 4 newest alerts and updates for this person, read or not (Part 11). The rest are on the Alerts page. */
    private function latestAlertsFor(User $user): Collection
    {
        return $user->notifications()->latest()->take(4)->get();
    }
}
