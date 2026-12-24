<?php

namespace App\Http\Controllers;

use App\Enums\IncidentStatus;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Support\Districts;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The verification queue (C04): government officers check new civilian reports,
 * then verify them (FR-17) or reject them with a reason, also as a duplicate (FR-19).
 * The routes allow government officers only (role:government_officer).
 */
class VerificationController extends Controller
{
    /** Reports waiting for a decision (FR-16): most serious first, then the longest waiting. */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'district' => ['nullable', Rule::in(Districts::names())],
            'type' => ['nullable', 'integer', 'exists:disaster_types,disaster_type_id'],
        ]);

        $reports = Incident::awaitingVerification()
            ->with(['disasterType', 'reporter'])
            ->withCount('media')
            ->when($filters['district'] ?? null, fn ($query, $district) => $query->inDistrict($district))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('disaster_type_id', $type))
            ->orderByDesc('severity')
            ->oldest()
            ->paginate(20)
            ->withQueryString(); // keep the filters on page 2, 3...

        return view('verification.index', [
            'reports' => $reports,
            'waitingTotal' => Incident::awaitingVerification()->count(),
            'districts' => Districts::names(),
            'disasterTypes' => DisasterType::orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function verify(Request $request, Incident $incident): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $done = $this->whileStillWaiting($incident, fn (Incident $report) => $report->verify($request->user(), $data['note'] ?? null));

        if (! $done) {
            return $this->alreadyHandled($incident);
        }

        $sentTo = $incident->departments()->orderBy('name')->pluck('name');

        // Normally routing always finds at least the fallback department; the message still copes without one.
        $message = $sentTo->isEmpty()
            ? "Report #{$incident->id} verified. It is now Under Investigation."
            : "Report #{$incident->id} verified and sent to {$sentTo->join(', ', ' and ')}.";

        return redirect()->route('verification.index')->with('status', $message);
    }

    public function reject(Request $request, Incident $incident): RedirectResponse
    {
        // Only a nearby report of the same type that officers are already handling can be chosen (FR-19).
        $candidates = $incident->duplicateCandidates();

        $data = $request->validate([
            'duplicate_of_id' => ['nullable', 'integer', Rule::in($candidates->modelKeys())],
            'reason' => ['nullable', 'required_without:duplicate_of_id', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required_without' => 'Write why this report is rejected. The reporter will see it.',
            'reason.min' => 'Please give a clearer reason (at least 5 characters).',
            'duplicate_of_id.in' => 'That report is no longer a possible match. Please choose again.',
        ]);

        $duplicateOf = $candidates->firstWhere('id', $data['duplicate_of_id'] ?? null);
        $reason = $data['reason']
            ?? "Same incident as report #{$duplicateOf->id}, which officers are already handling.";

        $done = $this->whileStillWaiting($incident, fn (Incident $report) => $report->reject($request->user(), $reason, $duplicateOf));

        if (! $done) {
            return $this->alreadyHandled($incident);
        }

        return redirect()->route('verification.index')
            ->with('status', "Report #{$incident->id} rejected. The reporter can see your reason.");
    }

    /**
     * Runs $action only if the report is still waiting, and returns whether it ran.
     * lockForUpdate() locks the report's row until the transaction ends. If two officers
     * click at the same moment, the second one waits here, then sees the new status.
     */
    private function whileStillWaiting(Incident $incident, Closure $action): bool
    {
        return DB::transaction(function () use ($incident, $action) {
            $report = Incident::lockForUpdate()->findOrFail($incident->id);

            if ($report->status !== IncidentStatus::Reported) {
                return false;
            }

            $action($report);

            return true;
        });
    }

    private function alreadyHandled(Incident $incident): RedirectResponse
    {
        $status = $incident->fresh()->status->label();

        return redirect()->route('incidents.show', $incident)
            ->with('warning', "Report #{$incident->id} was already handled by another officer: it is now {$status}.");
    }
}
