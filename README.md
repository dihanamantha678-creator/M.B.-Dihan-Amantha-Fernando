# C04 Media upload and report verification

Owner: Thevni | Requirements: FR-14 to FR-19 | Files: 11

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/IncidentMediaController.php` | Controller |
| `app/Http/Controllers/VerificationController.php` | Controller |
| `app/Enums/MediaType.php` | Enum |
| `app/Events/IncidentVerified.php` | Event |
| `app/Models/IncidentMedia.php` | Model |
| `app/Policies/IncidentPolicy.php` | Policy (who may do what) |
| `resources/views/verification/index.blade.php` | View (Blade) |
| `resources/views/errors/413.blade.php` | View (Blade) |
| `database/migrations/2026_12_14_100007_create_incident_media_table.php` | Migration (table) |
| `tests/Feature/Incidents/ReportEvidenceTest.php` | Test |
| `tests/Feature/Incidents/VerificationTest.php` | Test |

## Routes (from routes/web.php)

```
line 98: Route::get('/reports/{incident}/media/{media}', IncidentMediaController::class)
line 147: Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');
line 148: Route::post('/reports/{incident}/verify', [VerificationController::class, 'verify'])->whereNumber('incident')->name('incidents.verify');
line 149: Route::post('/reports/{incident}/reject', [VerificationController::class, 'reject'])->whereNumber('incident')->name('incidents.reject');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Incidents/ReportEvidenceTest.php tests/Feature/Incidents/VerificationTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Only JPG, PNG and MP4 files up to 20 MB, checked by real file type, and at most 5 files
- [ ] Files are stored on the private local disk, not the public one
- [ ] The file route lets in only officers and the reporter; anyone else gets 403
- [ ] Verify sets status = under_investigation, verified_by and verified_at, and adds a status_updates row
- [ ] IncidentVerified is fired once, after the database change is saved
- [ ] Reject needs a reason, unless a duplicate report is chosen
- [ ] Two officers deciding at the same moment cannot both succeed

