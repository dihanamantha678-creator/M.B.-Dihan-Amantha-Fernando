<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Incident;
use App\Models\User;
use App\Notifications\IncidentSharedWithDepartment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Share an incident with another department (FR-64), from the report page. */
class IncidentShareController extends Controller
{
    public function store(Request $request, Incident $incident): RedirectResponse
    {
        // IncidentPolicy::share(): government officers, and officers of the departments it was sent to.
        Gate::authorize('share', $incident);

        // A named error bag, so a mistake here shows under this form, not under the stage form.
        $data = $request->validateWithBag('share', [
            'department_id' => [
                'required', 'integer',
                Rule::exists('departments', 'department_id'),
                Rule::notIn($incident->departments->modelKeys()),
            ],
            'share_note' => ['nullable', 'string', 'max:500'],
        ], [
            'department_id.required' => 'Choose the department to share it with.',
            'department_id.integer' => 'Choose a department from the list.',
            'department_id.exists' => 'Choose a department from the list.',
            'department_id.not_in' => 'That department already has this incident.',
            'share_note.max' => 'A note can be at most 500 characters.',
        ]);

        $department = Department::findOrFail($data['department_id']);
        $share = $incident->shareWith($department, $request->user(), $data['share_note'] ?? null);

        // Another officer shared it, or closed it, between this page loading and the click.
        if (! $share) {
            $incident->refresh();
            $reason = $incident->status->isBeingHandled()
                ? 'That department already has this incident.'
                : "This incident is now {$incident->status->label()}, so it can't be shared.";

            return redirect()->route('incidents.show', $incident)->withErrors(['department_id' => $reason], 'share');
        }

        // Tell the new department's officers: they decide which teams to send.
        $officers = User::active()
            ->where('role', Role::DepartmentOfficer)
            ->where('department_id', $department->id)
            ->get();
        Notification::send($officers, new IncidentSharedWithDepartment($share));

        $told = $officers->isEmpty()
            ? 'Nobody in that department has an officer account yet, so nobody was told.'
            : $officers->count().' '.Str::plural('officer', $officers->count()).' told.';

        return redirect()->route('incidents.show', $incident)
            ->with('status', "Shared with {$department->name}. {$told}");
    }
}
