<?php

use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DisasterTypeController;
use App\Http\Controllers\Admin\EvacuationRouteController;
use App\Http\Controllers\Admin\FacilityController;
use App\Http\Controllers\Admin\PlacesController;
use App\Http\Controllers\Admin\RoutingController;
use App\Http\Controllers\Admin\SmsLogController;
use App\Http\Controllers\Admin\TeamController as AdminTeamController; // not the department officers' TeamController
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentIncidentController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\IncidentHistoryController;
use App\Http\Controllers\IncidentMediaController;
use App\Http\Controllers\IncidentShareController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StageController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

/*
| Public landing page. Logged-in users go straight to their dashboard.
*/
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : view('welcome');
})->name('home');

/*
| Only for visitors who are NOT logged in (C01).
*/
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    // Password reset (FR-04). The email link points to the 'password.reset' route.
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

/*
| Only for logged-in users. Role-specific pages add ->middleware('role:...') (C02).
*/
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Alerts and updates for the logged-in person (C06, FR-27, FR-28).
    // The GIS map (C09): every logged-in person, each seeing what they may see.
    Route::get('/map', [MapController::class, 'index'])->name('map.index');
    Route::get('/map/data', [MapController::class, 'data'])->name('map.data');

    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::patch('/alerts/{notification}/read', [AlertController::class, 'markRead'])->whereUuid('notification')->name('alerts.read');
    Route::post('/alerts/read-all', [AlertController::class, 'markAllRead'])->name('alerts.read-all');

    // Browser push on this device (FR-30), called by resources/js/push.js.
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.store');
        Route::post('/push-subscriptions/check', [PushSubscriptionController::class, 'check'])->name('push.check');
        Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
    });

    // Own profile, home location and password (FR-03).
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Disaster reports (C03, FR-10 to FR-13). IncidentPolicy decides who may report and who may view.
    // '/reports/new' comes before '/reports/{incident}', and {incident} must be a number.
    Route::get('/reports', [IncidentController::class, 'index'])->name('incidents.index');
    Route::get('/reports/new', [IncidentController::class, 'create'])->name('incidents.create');
    Route::post('/reports', [IncidentController::class, 'store'])->name('incidents.store');
    Route::get('/reports/{incident}', [IncidentController::class, 'show'])->whereNumber('incident')->name('incidents.show');

    // The changing parts of a report page, fetched by the browser for live updates (FR-44).
    Route::get('/reports/{incident}/live', [IncidentController::class, 'live'])->whereNumber('incident')->name('incidents.live');

    // One evidence file (NFR-07). scopeBindings(): the file must belong to that report, or it is a 404.
    Route::get('/reports/{incident}/media/{media}', IncidentMediaController::class)
        ->whereNumber(['incident', 'media'])
        ->scopeBindings()
        ->name('incidents.media.show');

    // Announcements (C11, FR-61, FR-62). AnnouncementPolicy decides who may read and send them.
    // '/announcements/new' comes before '/announcements/{announcement}', which must be a number.
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/announcements/new', [AnnouncementController::class, 'create'])->name('announcements.create');
    Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->whereNumber('announcement')->name('announcements.show');

    // An incident's message thread (C11, FR-60). IncidentPolicy::postMessage decides who may write.
    Route::post('/reports/{incident}/messages', [MessageController::class, 'store'])
        ->whereNumber('incident')
        ->name('incidents.messages.store');

    // Incident history and reports (C12, FR-57 to FR-59): officers. IncidentPolicy::viewAny decides.
    Route::get('/history', [IncidentHistoryController::class, 'index'])->name('history.index');
    Route::get('/history/export.csv', [IncidentHistoryController::class, 'csv'])->name('history.csv');
    Route::get('/history/export.pdf', [IncidentHistoryController::class, 'pdf'])->name('history.pdf');

    // Share an incident with another department (C11, FR-64). IncidentPolicy::share decides who may.
    Route::post('/reports/{incident}/shares', [IncidentShareController::class, 'store'])
        ->whereNumber('incident')
        ->name('incidents.shares.store');

    // Incidents routed to my department (C07, FR-34) and its response teams: department officers only.
    Route::middleware('role:department_officer')->group(function () {
        Route::get('/department/incidents', [DepartmentIncidentController::class, 'index'])->name('department.incidents.index');
        Route::get('/department/teams', [TeamController::class, 'index'])->name('department.teams.index');
    });

    // Sending teams and releasing them (C07, FR-35, FR-36). The policies decide who may.
    Route::post('/reports/{incident}/dispatches', [DispatchController::class, 'store'])
        ->whereNumber('incident')->name('incidents.dispatches.store');
    Route::post('/dispatches/{dispatch}/release', [DispatchController::class, 'release'])
        ->whereNumber('dispatch')->name('dispatches.release');

    // Moving an incident to its next stage (C08, FR-42). IncidentPolicy::updateStage decides who may.
    Route::patch('/reports/{incident}/stage', [StageController::class, 'update'])
        ->whereNumber('incident')->name('incidents.stage.update');

    // A team's current position (FR-37): its own responders and its department's officers.
    Route::patch('/teams/{team}/location', [TeamController::class, 'updateLocation'])
        ->whereNumber('team')->name('teams.location.update');

    // Verification queue (C04, FR-16, FR-17, FR-19): government officers only.
    Route::middleware('role:government_officer')->group(function () {
        Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');
        Route::post('/reports/{incident}/verify', [VerificationController::class, 'verify'])->whereNumber('incident')->name('incidents.verify');
        Route::post('/reports/{incident}/reject', [VerificationController::class, 'reject'])->whereNumber('incident')->name('incidents.reject');
    });
});

/*
| Admins only (C02, FR-07). There is no delete route on purpose: accounts are deactivated,
| never deleted, so their reports and activity log entries stay linked to them (NFR-08).
*/
// Analytics (C10, FR-52 to FR-56): government officers and admins.
Route::get('/analytics', [AnalyticsController::class, 'index'])
    ->middleware(['auth', 'role:government_officer,admin'])->name('analytics.index');

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::patch('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');

    // Departments, their response teams and the routing rules (C07, FR-33).
    // No route deletes a department: incidents, officers and teams keep pointing at it.
    Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
    Route::get('/departments/create', [DepartmentController::class, 'create'])->name('departments.create');
    Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
    Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
    Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
    Route::post('/departments/{department}/teams', [AdminTeamController::class, 'store'])->name('teams.store');
    Route::put('/teams/{team}', [AdminTeamController::class, 'update'])->name('teams.update');
    Route::delete('/teams/{team}', [AdminTeamController::class, 'destroy'])->name('teams.destroy');
    Route::get('/routing', [RoutingController::class, 'edit'])->name('routing.edit');
    Route::put('/routing', [RoutingController::class, 'update'])->name('routing.update');

    // Alert radius and safety advice per disaster type (C05, FR-22), and the simulated SMS (FR-26).
    Route::get('/disaster-types', [DisasterTypeController::class, 'edit'])->name('disaster-types.edit');
    Route::put('/disaster-types', [DisasterTypeController::class, 'update'])->name('disaster-types.update');
    Route::get('/sms', [SmsLogController::class, 'index'])->name('sms.index');

    // Shelters, hospitals and evacuation routes on the map (C09, FR-49).
    Route::get('/places', [PlacesController::class, 'index'])->name('places.index');
    Route::get('/facilities/create', [FacilityController::class, 'create'])->name('facilities.create');
    Route::post('/facilities', [FacilityController::class, 'store'])->name('facilities.store');
    Route::get('/facilities/{facility}/edit', [FacilityController::class, 'edit'])->name('facilities.edit');
    Route::put('/facilities/{facility}', [FacilityController::class, 'update'])->name('facilities.update');
    Route::delete('/facilities/{facility}', [FacilityController::class, 'destroy'])->name('facilities.destroy');
    Route::get('/evacuation-routes/create', [EvacuationRouteController::class, 'create'])->name('evacuation-routes.create');
    Route::post('/evacuation-routes', [EvacuationRouteController::class, 'store'])->name('evacuation-routes.store');
    Route::get('/evacuation-routes/{evacuationRoute}/edit', [EvacuationRouteController::class, 'edit'])->name('evacuation-routes.edit');
    Route::put('/evacuation-routes/{evacuationRoute}', [EvacuationRouteController::class, 'update'])->name('evacuation-routes.update');
    Route::delete('/evacuation-routes/{evacuationRoute}', [EvacuationRouteController::class, 'destroy'])->name('evacuation-routes.destroy');
});
