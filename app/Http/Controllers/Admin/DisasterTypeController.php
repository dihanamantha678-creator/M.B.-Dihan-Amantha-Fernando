<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DisasterTypeRequest;
use App\Models\ActivityLog;
use App\Models\DisasterType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Alert settings (C05, FR-22): each disaster type's alert radius and safety advice. Admins only.
 * Each alert keeps a copy of the radius and advice it was sent with, so a change here
 * never rewrites alerts already sent.
 */
class DisasterTypeController extends Controller
{
    public function edit(): View
    {
        return view('admin.disaster-types.edit', ['types' => DisasterType::orderBy('name')->get()]);
    }

    public function update(DisasterTypeRequest $request): RedirectResponse
    {
        $changes = [];

        DB::transaction(function () use ($request, &$changes) {
            foreach ($request->disasterTypes() as $type) {
                $type->fill([
                    'alert_radius_km' => $request->validated("types.{$type->id}.alert_radius_km"),
                    'safety_instructions' => trim($request->validated("types.{$type->id}.safety_instructions")),
                ]);

                $parts = [];
                if ($type->isDirty('alert_radius_km')) {
                    $parts[] = 'radius '.(float) $type->getOriginal('alert_radius_km').' to '.(float) $type->alert_radius_km.' km';
                }
                if ($type->isDirty('safety_instructions')) {
                    $parts[] = 'new safety advice';
                }
                if ($parts) {
                    $type->save();
                    $changes[] = "{$type->name}: ".implode(', ', $parts);
                }
            }

            if ($changes) {
                ActivityLog::record('alerts.settings_updated', 'Changed alert settings. '.implode('. ', $changes));
            }
        });

        return redirect()->route('admin.disaster-types.edit')->with('status', $changes
            ? 'Saved. '.implode('. ', $changes).'. New alerts use these settings.'
            : 'Nothing changed.');
    }
}
