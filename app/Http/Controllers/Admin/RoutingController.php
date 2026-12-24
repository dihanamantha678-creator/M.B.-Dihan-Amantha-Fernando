<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoutingRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\DisasterType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Routing rules (C07, FR-31, FR-33): which departments receive each disaster type.
 * A verified incident is sent using the rules as they are at that moment
 * (Incident::routeToDepartments), so a change never moves incidents already sent.
 */
class RoutingController extends Controller
{
    public function edit(): View
    {
        $departments = Department::withCount('disasterTypes')->orderBy('name')->get();

        return view('admin.routing.edit', [
            'types' => DisasterType::with('departments')->orderBy('name')->get(),
            'departments' => $departments,
            // A department that receives nothing gets no new incidents: worth a warning (FR-32).
            'unused' => $departments->where('disaster_types_count', 0),
        ]);
    }

    public function update(RoutingRequest $request): RedirectResponse
    {
        $codes = Department::pluck('code', 'department_id');
        $changes = [];

        DB::transaction(function () use ($request, $codes, &$changes) {
            foreach ($request->disasterTypes() as $type) {
                // sync() adds the ticked departments that are missing and removes the unticked ones.
                $result = $type->departments()->sync(array_map('intval', $request->validated("rules.{$type->id}")));

                $parts = [];
                if ($result['attached']) {
                    $parts[] = 'added '.collect($result['attached'])->map(fn ($id) => $codes[$id])->join(', ');
                }
                if ($result['detached']) {
                    $parts[] = 'removed '.collect($result['detached'])->map(fn ($id) => $codes[$id])->join(', ');
                }
                if ($parts) {
                    $changes[] = "{$type->name}: ".implode(', ', $parts);
                }
            }

            if ($changes) {
                ActivityLog::record('routing.updated', 'Changed routing. '.implode('. ', $changes));
            }
        });

        if (! $changes) {
            return redirect()->route('admin.routing.edit')->with('status', 'Nothing changed.');
        }

        $count = count($changes);

        return redirect()->route('admin.routing.edit')->with('status',
            "Routing saved: {$count} disaster ".($count === 1 ? 'type' : 'types').' changed. The change applies to incidents verified from now on.');
    }
}
