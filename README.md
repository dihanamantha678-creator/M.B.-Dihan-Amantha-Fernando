# C08 Status tracking

Owner: Desindu | Requirements: FR-40 to FR-44 | Files: 13

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/StageController.php` | Controller |
| `app/Http/Requests/Incidents/UpdateStageRequest.php` | Form request (validation) |
| `app/Enums/IncidentStatus.php` | Enum |
| `app/Events/IncidentStatusChanged.php` | Event |
| `app/Models/StatusUpdate.php` | Model |
| `resources/views/incidents/partials/history.blade.php` | View (Blade) |
| `resources/views/incidents/partials/progress.blade.php` | View (Blade) |
| `resources/views/incidents/partials/stage.blade.php` | View (Blade) |
| `resources/views/partials/stage-track.blade.php` | View (Blade) |
| `resources/views/partials/status-badge.blade.php` | View (Blade) |
| `database/migrations/2026_12_14_100010_create_status_updates_table.php` | Migration (table) |
| `tests/Feature/Incidents/StageUpdateTest.php` | Test |
| `tests/Unit/IncidentStatusTest.php` | Test |

## Routes (from routes/web.php)

```
line 138: Route::patch('/reports/{incident}/stage', [StageController::class, 'update'])
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Incidents/StageUpdateTest.php tests/Unit/IncidentStatusTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Only valid stage changes are allowed; for example, Reported cannot jump straight to Closed
- [ ] Area Evacuated can be skipped when nobody needs to leave
- [ ] Every change adds a status_updates row with old status, new status, officer, time and note
- [ ] Department officers can change only incidents routed to their department
- [ ] Closing without sending a team needs a note, which the reporter sees
- [ ] The timeline updates live for the reporter

