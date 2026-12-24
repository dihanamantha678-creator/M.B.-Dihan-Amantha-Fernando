# C05 Nearby alert engine

Owner: Lakshan | Requirements: FR-20 to FR-23 | Files: 11

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Listeners/SendNearbyAlerts.php` | Listener |
| `app/Notifications/NearbyIncidentAlert.php` | Notification |
| `app/Models/Alert.php` | Model |
| `app/Models/Concerns/HasCoordinates.php` | Model |
| `app/Support/Distance.php` | Helper class |
| `app/Http/Controllers/Admin/DisasterTypeController.php` | Controller |
| `app/Http/Requests/Admin/DisasterTypeRequest.php` | Form request (validation) |
| `resources/views/admin/disaster-types/edit.blade.php` | View (Blade) |
| `database/migrations/2026_12_14_100011_create_alerts_table.php` | Migration (table) |
| `tests/Feature/Alerts/NearbyAlertTest.php` | Test |
| `tests/Unit/DistanceTest.php` | Test |

## Routes (from routes/web.php)

```
line 184: Route::get('/disaster-types', [DisasterTypeController::class, 'edit'])->name('disaster-types.edit');
line 185: Route::put('/disaster-types', [DisasterTypeController::class, 'update'])->name('disaster-types.update');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Alerts/NearbyAlertTest.php tests/Unit/DistanceTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Alerts go out only after a report is verified, never for a new unverified report
- [ ] The radius comes from the disaster type (alert_radius_km), and admins can change it
- [ ] The distance check uses ST_Distance_Sphere with longitude first, then latitude
- [ ] A user just inside the radius gets the alert, and one just outside does not
- [ ] Each alert states the type, severity, place and safety instructions
- [ ] The alert is saved in the database before it is sent

