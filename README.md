# C12 Incident history and reports

Owner: Thevni | Requirements: FR-57 to FR-59 | Files: 8

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/IncidentHistoryController.php` | Controller |
| `app/Support/IncidentSearch.php` | Helper class |
| `app/Support/IncidentCsv.php` | Helper class |
| `resources/views/history/index.blade.php` | View (Blade) |
| `resources/views/history/pdf.blade.php` | View (Blade) |
| `resources/views/history/partials/pdf-table.blade.php` | View (Blade) |
| `tests/Feature/History/IncidentExportTest.php` | Test |
| `tests/Feature/History/IncidentHistoryTest.php` | Test |

## Routes (from routes/web.php)

```
line 116: Route::get('/history', [IncidentHistoryController::class, 'index'])->name('history.index');
line 117: Route::get('/history/export.csv', [IncidentHistoryController::class, 'csv'])->name('history.csv');
line 118: Route::get('/history/export.pdf', [IncidentHistoryController::class, 'pdf'])->name('history.pdf');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/History/IncidentExportTest.php tests/Feature/History/IncidentHistoryTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] The filters for date, disaster type, district and status work together
- [ ] Department officers see only their department's incidents
- [ ] The CSV and PDF exports hold the same rows as the filtered screen
- [ ] Exports leave out reporters' phone numbers and emails
- [ ] Civilians get 403 on the history page and both exports

