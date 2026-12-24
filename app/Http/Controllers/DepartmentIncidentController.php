<?php

namespace App\Http\Controllers;

use App\Enums\IncidentStatus;
use App\Models\Incident;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The incidents routed to a department officer's own department (C07, FR-34),
 * and the ones other officers shared with it (FR-64).
 * The route allows department officers only (role:department_officer).
 */
class DepartmentIncidentController extends Controller
{
    /** The three tabs, and the stages each one shows. */
    private const TABS = [
        'waiting' => [IncidentStatus::UnderInvestigation],
        'responding' => [IncidentStatus::ResponseDispatched, IncidentStatus::AreaEvacuated, IncidentStatus::UnderControl],
        'closed' => [IncidentStatus::Closed],
    ];

    /** The tab an incident is listed on, for links back to the list ('waiting' if none fits). */
    public static function tabFor(IncidentStatus $status): string
    {
        foreach (self::TABS as $tab => $stages) {
            if (in_array($status, $stages, true)) {
                return $tab;
            }
        }

        return 'waiting';
    }

    public function index(Request $request): View
    {
        $show = $request->validate(['show' => ['nullable', Rule::in(array_keys(self::TABS))]])['show'] ?? 'waiting';
        $department = $request->user()->department;

        // An officer with no department sees an empty page with a note, not an error.
        $base = fn () => $department
            ? Incident::forDepartment($department->id)
            : Incident::whereRaw('1 = 0');

        return view('department.incidents', [
            'department' => $department,
            'show' => $show,
            'counts' => collect(self::TABS)->map(fn (array $stages) => $base()->whereIn('status', $stages)->count()),
            'incidents' => $base()
                ->whereIn('status', self::TABS[$show])
                ->with(['disasterType', 'departments', 'shares.sharer.department'])
                ->orderByDesc('severity')
                ->orderBy('verified_at') // longest waiting first among the same severity
                ->paginate(20)
                ->withQueryString(),
        ]);
    }
}
