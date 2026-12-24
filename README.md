# C03 Disaster report submission

Owner: Thevni | Requirements: FR-10 to FR-13 | Files: 22

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

**Note:** The report form has no map for dragging the pin (FR-12, a Should). The map picker in C09 is used only by the admin forms.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/IncidentController.php` | Controller |
| `app/Http/Requests/Incidents/StoreIncidentRequest.php` | Form request (validation) |
| `app/Enums/LocationSource.php` | Enum |
| `app/Enums/Severity.php` | Enum |
| `app/Events/IncidentReported.php` | Event |
| `app/Models/Incident.php` | Model |
| `app/Models/DisasterType.php` | Model |
| `resources/views/incidents/create.blade.php` | View (Blade) |
| `resources/views/incidents/index.blade.php` | View (Blade) |
| `resources/views/incidents/show.blade.php` | View (Blade) |
| `resources/views/partials/report-button.blade.php` | View (Blade) |
| `resources/views/partials/report-item.blade.php` | View (Blade) |
| `resources/views/partials/severity-badge.blade.php` | View (Blade) |
| `database/migrations/2026_12_14_100004_create_disaster_types_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100006_create_incidents_table.php` | Migration (table) |
| `database/migrations/2026_12_16_100000_add_location_source_to_incidents_table.php` | Migration (table) |
| `database/factories/IncidentFactory.php` | Factory (test data) |
| `database/seeders/DisasterTypeSeeder.php` | Seeder (sample data) |
| `database/seeders/IncidentSeeder.php` | Seeder (sample data) |
| `tests/Feature/Incidents/ReportIncidentTest.php` | Test |
| `tests/Feature/Incidents/IncidentPageNavigationTest.php` | Test |
| `tests/Unit/PlaceWordingTest.php` | Test |

## Routes (from routes/web.php)

```
line 89: Route::get('/reports', [IncidentController::class, 'index'])->name('incidents.index');
line 90: Route::get('/reports/new', [IncidentController::class, 'create'])->name('incidents.create');
line 91: Route::post('/reports', [IncidentController::class, 'store'])->name('incidents.store');
line 92: Route::get('/reports/{incident}', [IncidentController::class, 'show'])->whereNumber('incident')->name('incidents.show');
line 95: Route::get('/reports/{incident}/live', [IncidentController::class, 'live'])->whereNumber('incident')->name('incidents.live');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Incidents/ReportIncidentTest.php tests/Feature/Incidents/IncidentPageNavigationTest.php tests/Unit/PlaceWordingTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] reported_by comes from the logged-in user, never from a form field
- [ ] Disaster type, severity (1 to 5) and a description of 10 or more characters are required
- [ ] When GPS is refused, the home location or district centre is used, and a landmark is required
- [ ] location_source is saved as gps, home, typed or district
- [ ] A civilian's new report is saved with status = reported
- [ ] My reports shows only the user's own reports, newest first

