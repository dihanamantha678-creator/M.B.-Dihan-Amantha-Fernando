# C10 Analytics dashboard

Owner: Dihan | Requirements: FR-52 to FR-56 | Files: 23

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/AnalyticsController.php` | Controller |
| `app/Http/Controllers/DashboardController.php` | Controller |
| `app/Support/Analytics.php` | Helper class |
| `app/Support/Duration.php` | Helper class |
| `app/Support/Greeting.php` | Helper class |
| `resources/views/analytics/index.blade.php` | View (Blade) |
| `resources/views/analytics/partials/bars.blade.php` | View (Blade) |
| `resources/views/analytics/partials/months.blade.php` | View (Blade) |
| `resources/views/dashboard/admin.blade.php` | View (Blade) |
| `resources/views/dashboard/civilian.blade.php` | View (Blade) |
| `resources/views/dashboard/department.blade.php` | View (Blade) |
| `resources/views/dashboard/government.blade.php` | View (Blade) |
| `resources/views/dashboard/responder.blade.php` | View (Blade) |
| `resources/views/dashboard/partials/announcements.blade.php` | View (Blade) |
| `resources/views/dashboard/partials/latest-alerts.blade.php` | View (Blade) |
| `resources/views/dashboard/partials/meter-list.blade.php` | View (Blade) |
| `resources/views/dashboard/partials/ring.blade.php` | View (Blade) |
| `resources/views/dashboard/partials/week-chart.blade.php` | View (Blade) |
| `database/seeders/AnalyticsHistorySeeder.php` | Seeder (sample data) |
| `tests/Feature/Analytics/AnalyticsTest.php` | Test |
| `tests/Feature/Dashboard/CivilianDashboardTest.php` | Test |
| `tests/Feature/Dashboard/DashboardRedesignTest.php` | Test |
| `tests/Unit/DurationTest.php` | Test |

## Routes (from routes/web.php)

```
line 64: Route::get('/dashboard', DashboardController::class)->name('dashboard');
line 158: Route::get('/analytics', [AnalyticsController::class, 'index'])
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Analytics/AnalyticsTest.php tests/Feature/Dashboard/CivilianDashboardTest.php tests/Feature/Dashboard/DashboardRedesignTest.php tests/Unit/DurationTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Counts by disaster type and district match the database
- [ ] Average response time runs from Reported to the first dispatch, per department
- [ ] Monthly trends, resource use and high-risk districts show the right numbers
- [ ] Only government officers and admins can open the analytics page

