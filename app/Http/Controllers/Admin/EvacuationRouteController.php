<?php

namespace App\Http\Controllers\Admin;

use App\Events\MapChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EvacuationRouteRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\EvacuationRoute;
use App\Models\Facility;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Adding, editing and removing evacuation routes (C09, FR-49): admins only.
 * Every change is logged, and every open map redraws its routes (MapChanged).
 */
class EvacuationRouteController extends Controller
{
    public function create(): View
    {
        return view('admin.evacuation-routes.create', ['evacuationRoute' => new EvacuationRoute(['path' => []]), 'points' => '', ...$this->choices()]);
    }

    public function store(EvacuationRouteRequest $request): RedirectResponse
    {
        $route = EvacuationRoute::create($request->routeAttributes());
        ActivityLog::record('evacuation_route.created', "Added evacuation route {$route->name}", $route);
        MapChanged::dispatch('places');

        return redirect()->route('admin.places.index')->with('status', "{$route->name} added. It is on the map now.");
    }

    public function edit(EvacuationRoute $evacuationRoute): View
    {
        return view('admin.evacuation-routes.edit', [
            'evacuationRoute' => $evacuationRoute,
            'points' => EvacuationRouteRequest::pointsText($evacuationRoute->path ?? []),
            ...$this->choices(),
        ]);
    }

    public function update(EvacuationRouteRequest $request, EvacuationRoute $evacuationRoute): RedirectResponse
    {
        $evacuationRoute->update($request->routeAttributes());
        ActivityLog::record('evacuation_route.updated', "Updated evacuation route {$evacuationRoute->name}", $evacuationRoute);
        MapChanged::dispatch('places');

        return redirect()->route('admin.places.index')->with('status', "{$evacuationRoute->name} saved.");
    }

    public function destroy(EvacuationRoute $evacuationRoute): RedirectResponse
    {
        // Incidents find their nearest route each time (FR-50), so nothing else needs changing.
        $evacuationRoute->delete();
        ActivityLog::record('evacuation_route.removed', "Removed evacuation route {$evacuationRoute->name}");
        MapChanged::dispatch('places');

        return redirect()->route('admin.places.index')->with('status', "{$evacuationRoute->name} removed from the map.");
    }

    /** The lists for the form: who plans the route, and the shelters and hospitals it can end at. */
    private function choices(): array
    {
        return [
            'departments' => Department::orderBy('name')->get(['department_id', 'name']),
            'facilities' => Facility::orderBy('district')->orderBy('name')->get(['facility_id', 'name', 'district', 'type']),
        ];
    }
}
