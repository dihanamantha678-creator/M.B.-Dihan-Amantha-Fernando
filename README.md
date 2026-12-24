# C09 GIS map

Owner: Dihan | Requirements: FR-45 to FR-51 | Files: 35

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/MapController.php` | Controller |
| `app/Http/Controllers/Admin/PlacesController.php` | Controller |
| `app/Http/Controllers/Admin/FacilityController.php` | Controller |
| `app/Http/Controllers/Admin/EvacuationRouteController.php` | Controller |
| `app/Http/Requests/Admin/FacilityRequest.php` | Form request (validation) |
| `app/Http/Requests/Admin/EvacuationRouteRequest.php` | Form request (validation) |
| `app/Events/MapChanged.php` | Event |
| `app/Listeners/RefreshMaps.php` | Listener |
| `app/Enums/FacilityType.php` | Enum |
| `app/Models/Facility.php` | Model |
| `app/Models/EvacuationRoute.php` | Model |
| `app/Support/Directions.php` | Helper class |
| `resources/views/map/index.blade.php` | View (Blade) |
| `resources/views/map/partials/filter.blade.php` | View (Blade) |
| `resources/views/admin/places/index.blade.php` | View (Blade) |
| `resources/views/admin/facilities/create.blade.php` | View (Blade) |
| `resources/views/admin/facilities/edit.blade.php` | View (Blade) |
| `resources/views/admin/facilities/partials/form.blade.php` | View (Blade) |
| `resources/views/admin/evacuation-routes/create.blade.php` | View (Blade) |
| `resources/views/admin/evacuation-routes/edit.blade.php` | View (Blade) |
| `resources/views/admin/evacuation-routes/partials/form.blade.php` | View (Blade) |
| `resources/views/partials/nearest-place.blade.php` | View (Blade) |
| `resources/js/map.js` | JavaScript |
| `resources/js/map-picker.js` | JavaScript |
| `database/migrations/2026_12_14_100014_create_facilities_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100015_create_evacuation_routes_table.php` | Migration (table) |
| `database/migrations/2026_12_24_100000_link_facilities_and_evacuation_routes.php` | Migration (table) |
| `database/seeders/FacilitySeeder.php` | Seeder (sample data) |
| `database/seeders/EvacuationRouteSeeder.php` | Seeder (sample data) |
| `tests/Feature/Admin/MapPlacesAdminTest.php` | Test |
| `tests/Feature/Admin/MapPlaceLinksTest.php` | Test |
| `tests/Feature/Map/LiveMapTest.php` | Test |
| `tests/Feature/Map/MapFilterTest.php` | Test |
| `tests/Feature/Map/MapTest.php` | Test |
| `tests/Feature/Dashboard/DirectionsTest.php` | Test |

## Routes (from routes/web.php)

```
line 68: Route::get('/map', [MapController::class, 'index'])->name('map.index');
line 69: Route::get('/map/data', [MapController::class, 'data'])->name('map.data');
line 189: Route::get('/places', [PlacesController::class, 'index'])->name('places.index');
line 190: Route::get('/facilities/create', [FacilityController::class, 'create'])->name('facilities.create');
line 191: Route::post('/facilities', [FacilityController::class, 'store'])->name('facilities.store');
line 192: Route::get('/facilities/{facility}/edit', [FacilityController::class, 'edit'])->name('facilities.edit');
line 193: Route::put('/facilities/{facility}', [FacilityController::class, 'update'])->name('facilities.update');
line 194: Route::delete('/facilities/{facility}', [FacilityController::class, 'destroy'])->name('facilities.destroy');
line 195: Route::get('/evacuation-routes/create', [EvacuationRouteController::class, 'create'])->name('evacuation-routes.create');
line 196: Route::post('/evacuation-routes', [EvacuationRouteController::class, 'store'])->name('evacuation-routes.store');
line 197: Route::get('/evacuation-routes/{evacuationRoute}/edit', [EvacuationRouteController::class, 'edit'])->name('evacuation-routes.edit');
line 198: Route::put('/evacuation-routes/{evacuationRoute}', [EvacuationRouteController::class, 'update'])->name('evacuation-routes.update');
line 199: Route::delete('/evacuation-routes/{evacuationRoute}', [EvacuationRouteController::class, 'destroy'])->name('evacuation-routes.destroy');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Admin/MapPlacesAdminTest.php tests/Feature/Admin/MapPlaceLinksTest.php tests/Feature/Map/LiveMapTest.php tests/Feature/Map/MapFilterTest.php tests/Feature/Map/MapTest.php tests/Feature/Dashboard/DirectionsTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Incident markers are coloured by severity, with alert circles drawn from alert_radius_km
- [ ] Shelters, hospitals and evacuation routes show on the map
- [ ] Response team locations show for officers only, and update live
- [ ] The filters for disaster type, severity and stage work together
- [ ] Only admins can add or edit shelters, hospitals and routes

