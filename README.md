# C01 Registration and login

Owner: Nuwani | Requirements: FR-01 to FR-04 | Files: 25

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/Auth/LoginController.php` | Controller |
| `app/Http/Controllers/Auth/NewPasswordController.php` | Controller |
| `app/Http/Controllers/Auth/PasswordResetLinkController.php` | Controller |
| `app/Http/Controllers/Auth/RegisterController.php` | Controller |
| `app/Http/Controllers/ProfileController.php` | Controller |
| `app/Http/Requests/Auth/LoginRequest.php` | Form request (validation) |
| `app/Http/Requests/Auth/RegisterRequest.php` | Form request (validation) |
| `app/Http/Requests/Concerns/ValidatesHomeLocation.php` | Form request (validation) |
| `app/Http/Requests/Profile/ProfileUpdateRequest.php` | Form request (validation) |
| `resources/views/auth/forgot-password.blade.php` | View (Blade) |
| `resources/views/auth/login.blade.php` | View (Blade) |
| `resources/views/auth/partials/visual.blade.php` | View (Blade) |
| `resources/views/auth/register.blade.php` | View (Blade) |
| `resources/views/auth/reset-password.blade.php` | View (Blade) |
| `resources/views/components/auth-field.blade.php` | View (Blade) |
| `resources/views/profile/edit.blade.php` | View (Blade) |
| `resources/views/welcome.blade.php` | View (Blade) |
| `database/migrations/0001_01_01_000000_create_users_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100003_add_dmeas_fields_to_users_table.php` | Migration (table) |
| `database/factories/UserFactory.php` | Factory (test data) |
| `tests/Feature/Auth/LoginPageDesignTest.php` | Test |
| `tests/Feature/Auth/LoginTest.php` | Test |
| `tests/Feature/Auth/PasswordResetTest.php` | Test |
| `tests/Feature/Auth/RegistrationTest.php` | Test |
| `tests/Feature/Profile/ProfileTest.php` | Test |

## Routes (from routes/web.php)

```
line 46: Route::get('/register', [RegisterController::class, 'create'])->name('register');
line 47: Route::post('/register', [RegisterController::class, 'store']);
line 49: Route::get('/login', [LoginController::class, 'create'])->name('login');
line 50: Route::post('/login', [LoginController::class, 'store']);
line 53: Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
line 54: Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
line 55: Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
line 56: Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
line 63: Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
line 83: Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
line 84: Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
line 85: Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Auth/LoginPageDesignTest.php tests/Feature/Auth/LoginTest.php tests/Feature/Auth/PasswordResetTest.php tests/Feature/Auth/RegistrationTest.php tests/Feature/Profile/ProfileTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Registering saves role = civilian and a hashed password, never plain text
- [ ] A duplicate email is rejected with an error
- [ ] A wrong password shows an error, and a deactivated account (is_active = 0) cannot log in
- [ ] Logout ends the session: the session is invalidated and the CSRF token regenerated
- [ ] Forgot password emails a reset link, and the link sets a new password
- [ ] The profile page asks for the current password before changing it
- [ ] Every form has @csrf and is validated on the server, not only in the browser


## Also in this component

| File | What it is |
| --- | --- |
| `public/images/login-wildfire.jpg` | Photo on the split-screen login page |
