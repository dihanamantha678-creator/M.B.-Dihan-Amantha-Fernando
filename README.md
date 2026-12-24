# C07 Authority routing and dispatch

Owner: Desindu | Requirements: FR-31 to FR-39 | Files: 42

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/DepartmentIncidentController.php` | Controller |
| `app/Http/Controllers/DispatchController.php` | Controller |
| `app/Http/Controllers/TeamController.php` | Controller |
| `app/Http/Controllers/Admin/DepartmentController.php` | Controller |
| `app/Http/Controllers/Admin/TeamController.php` | Controller |
| `app/Http/Controllers/Admin/RoutingController.php` | Controller |
| `app/Http/Requests/Admin/DepartmentRequest.php` | Form request (validation) |
| `app/Http/Requests/Admin/TeamRequest.php` | Form request (validation) |
| `app/Http/Requests/Admin/RoutingRequest.php` | Form request (validation) |
| `app/Http/Requests/Dispatch/SendTeamsRequest.php` | Form request (validation) |
| `app/Http/Requests/Dispatch/UpdateTeamLocationRequest.php` | Form request (validation) |
| `app/Events/IncidentRouted.php` | Event |
| `app/Events/TeamsChanged.php` | Event |
| `app/Listeners/RouteIncidentToDepartments.php` | Listener |
| `app/Exceptions/DispatchRefused.php` | Exception |
| `app/Enums/TeamStatus.php` | Enum |
| `app/Models/Department.php` | Model |
| `app/Models/Dispatch.php` | Model |
| `app/Models/ResponseTeam.php` | Model |
| `app/Models/RoutingRule.php` | Model |
| `app/Policies/DispatchPolicy.php` | Policy (who may do what) |
| `app/Policies/ResponseTeamPolicy.php` | Policy (who may do what) |
| `resources/views/department/incidents.blade.php` | View (Blade) |
| `resources/views/department/teams.blade.php` | View (Blade) |
| `resources/views/incidents/partials/send-teams.blade.php` | View (Blade) |
| `resources/views/incidents/partials/teams.blade.php` | View (Blade) |
| `resources/views/admin/departments/create.blade.php` | View (Blade) |
| `resources/views/admin/departments/edit.blade.php` | View (Blade) |
| `resources/views/admin/departments/index.blade.php` | View (Blade) |
| `resources/views/admin/departments/partials/form.blade.php` | View (Blade) |
| `resources/views/admin/routing/edit.blade.php` | View (Blade) |
| `database/migrations/2026_12_14_100001_create_departments_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100002_create_response_teams_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100005_create_routing_rules_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100008_create_department_incident_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100009_create_dispatches_table.php` | Migration (table) |
| `database/seeders/DepartmentSeeder.php` | Seeder (sample data) |
| `database/seeders/ResponseTeamSeeder.php` | Seeder (sample data) |
| `database/seeders/RoutingRuleSeeder.php` | Seeder (sample data) |
| `tests/Feature/Admin/DepartmentManagementTest.php` | Test |
| `tests/Feature/Dispatch/DispatchTest.php` | Test |
| `tests/Feature/Dispatch/RoutingTest.php` | Test |

## Routes (from routes/web.php)

```
line 127: Route::get('/department/incidents', [DepartmentIncidentController::class, 'index'])->name('department.incidents.index');
line 128: Route::get('/department/teams', [TeamController::class, 'index'])->name('department.teams.index');
line 132: Route::post('/reports/{incident}/dispatches', [DispatchController::class, 'store'])
line 134: Route::post('/dispatches/{dispatch}/release', [DispatchController::class, 'release'])
line 142: Route::patch('/teams/{team}/location', [TeamController::class, 'updateLocation'])
line 172: Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
line 173: Route::get('/departments/create', [DepartmentController::class, 'create'])->name('departments.create');
line 174: Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
line 175: Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
line 176: Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
line 177: Route::post('/departments/{department}/teams', [AdminTeamController::class, 'store'])->name('teams.store');
line 178: Route::put('/teams/{team}', [AdminTeamController::class, 'update'])->name('teams.update');
line 179: Route::delete('/teams/{team}', [AdminTeamController::class, 'destroy'])->name('teams.destroy');
line 180: Route::get('/routing', [RoutingController::class, 'edit'])->name('routing.edit');
line 181: Route::put('/routing', [RoutingController::class, 'update'])->name('routing.update');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Admin/DepartmentManagementTest.php tests/Feature/Dispatch/DispatchTest.php tests/Feature/Dispatch/RoutingTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] A verified incident is routed to departments by the routing_rules for its disaster type
- [ ] Department officers see only incidents routed to their own department
- [ ] A team can be sent only if it belongs to the officer's department and is available
- [ ] A sent team is marked busy and cannot be sent elsewhere until it is released
- [ ] Team locations can be updated, but only by the people allowed to
- [ ] Admin changes to departments, teams and rules are saved and logged

