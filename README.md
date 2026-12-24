# Dashboards

Owner: Dihan | The five role dashboards, the side rail layout and the theme. Copied from the dmeas project on 24 Dec 2026.

| Dashboard | Who sees it | File |
| --- | --- | --- |
| Civilian | Members of the public | `resources/views/dashboard/civilian.blade.php` |
| Responder | Response team members | `resources/views/dashboard/responder.blade.php` |
| Department | Department officers | `resources/views/dashboard/department.blade.php` |
| Government | Government officers | `resources/views/dashboard/government.blade.php` |
| Admin | Admins | `resources/views/dashboard/admin.blade.php` |

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/DashboardController.php` | Controller: picks the dashboard for each role and loads its numbers |
| `app/Support/Greeting.php` | Helper: the greeting at the top of each dashboard |
| `app/Support/Initials.php` | Helper: the initials in the profile circle |
| `resources/views/dashboard/civilian.blade.php` | Civilian dashboard |
| `resources/views/dashboard/responder.blade.php` | Responder dashboard |
| `resources/views/dashboard/department.blade.php` | Department officer dashboard |
| `resources/views/dashboard/government.blade.php` | Government officer dashboard |
| `resources/views/dashboard/admin.blade.php` | Admin dashboard |
| `resources/views/dashboard/partials/ring.blade.php` | Ring chart |
| `resources/views/dashboard/partials/week-chart.blade.php` | Seven-day bar chart |
| `resources/views/dashboard/partials/meter-list.blade.php` | Meter list |
| `resources/views/dashboard/partials/latest-alerts.blade.php` | Latest alerts card |
| `resources/views/dashboard/partials/announcements.blade.php` | Announcements card |
| `resources/views/layouts/app.blade.php` | Main layout with the side rail |
| `resources/views/components/hero.blade.php` | Page header component |
| `resources/views/partials/stat.blade.php` | Stat card |
| `resources/views/partials/flash.blade.php` | Success and error messages |
| `resources/css/app.css` | Theme: colours, side rail, cards and charts |
| `tests/Feature/Dashboard/DashboardRedesignTest.php` | Test |
| `tests/Feature/Dashboard/CivilianDashboardTest.php` | Test |

## Also used by the dashboards

These files are in other branches:

- `resources/views/partials/report-button.blade.php`, `report-item.blade.php` and `severity-badge.blade.php` (C03)
- `resources/views/partials/status-badge.blade.php` (C08)
- `resources/views/partials/nearest-place.blade.php` (C09)
- `resources/views/announcements/partials/item.blade.php` (C11)

## Run the tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Dashboard/DashboardRedesignTest.php tests/Feature/Dashboard/CivilianDashboardTest.php
```
