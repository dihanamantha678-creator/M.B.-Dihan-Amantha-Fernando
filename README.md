# C02 Roles, user admin and activity logs

Owner: Nuwani | Requirements: FR-05 to FR-09 | Files: 16

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

**Note:** This project records the activity log (FR-08) but has no page to view it yet (FR-09, a Should).

## Files

| File | What it is |
| --- | --- |
| `app/Enums/Role.php` | Enum |
| `app/Http/Middleware/EnsureAccountIsActive.php` | Middleware |
| `app/Http/Middleware/EnsureUserHasRole.php` | Middleware |
| `app/Http/Controllers/Admin/UserController.php` | Controller |
| `app/Http/Requests/Admin/StaffUserRequest.php` | Form request (validation) |
| `app/Models/User.php` | Model |
| `app/Models/ActivityLog.php` | Model |
| `app/Notifications/StaffAccountCreated.php` | Notification |
| `resources/views/admin/users/create.blade.php` | View (Blade) |
| `resources/views/admin/users/edit.blade.php` | View (Blade) |
| `resources/views/admin/users/index.blade.php` | View (Blade) |
| `resources/views/admin/users/partials/form.blade.php` | View (Blade) |
| `database/migrations/2026_12_14_100018_create_activity_logs_table.php` | Migration (table) |
| `database/seeders/UserSeeder.php` | Seeder (sample data) |
| `tests/Feature/Admin/UserManagementTest.php` | Test |
| `tests/Feature/Auth/RoleAccessTest.php` | Test |

## Routes (from routes/web.php)

```
line 162: Route::get('/users', [UserController::class, 'index'])->name('users.index');
line 163: Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
line 164: Route::post('/users', [UserController::class, 'store'])->name('users.store');
line 165: Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
line 166: Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
line 167: Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
line 168: Route::patch('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Admin/UserManagementTest.php tests/Feature/Auth/RoleAccessTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Each route group is behind role middleware, for example role:admin
- [ ] A civilian who opens an admin page gets 403
- [ ] Admins create officer and responder accounts; officers need a department, responders a team
- [ ] An admin cannot deactivate their own account or change their own role
- [ ] A deactivated user is logged out on their next click
- [ ] Important actions add a row to activity_logs with the user, action and IP address
- [ ] Nothing lets anyone edit or delete activity log rows (NFR-08)

