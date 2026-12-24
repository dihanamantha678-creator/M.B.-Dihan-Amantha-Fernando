<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EvacuationRoute;
use App\Models\Facility;
use Illuminate\View\View;

/** The list of shelters, hospitals and evacuation routes on the map (C09, FR-49): admins only. */
class PlacesController extends Controller
{
    public function index(): View
    {
        return view('admin.places.index', [
            'facilities' => Facility::with('department')->orderBy('type')->orderBy('name')->get(),
            'routes' => EvacuationRoute::with(['department', 'destination'])->orderBy('district')->orderBy('name')->get(),
        ]);
    }
}
