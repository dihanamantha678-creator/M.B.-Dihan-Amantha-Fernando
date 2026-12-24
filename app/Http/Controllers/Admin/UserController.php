<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffUserRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\User;
use App\Notifications\StaffAccountCreated;
use App\Support\Districts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Admin user management (C02, FR-07): list and search accounts, create and edit staff accounts,
 * deactivate and reactivate any account. Every change is written to the activity log (FR-08).
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $role = Role::tryFrom((string) $request->query('role'));
        $status = $request->query('status'); // 'active', 'deactivated' or empty

        $users = User::query()
            ->with(['department', 'responseTeam'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($role, fn (Builder $q) => $q->where('role', $role))
            ->when($status === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'deactivated', fn (Builder $q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString(); // keep the filters on page 2, 3, ...

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::cases(),
            'filters' => ['search' => $search, 'role' => $role?->value, 'status' => $status],
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create', $this->formOptions(new User));
    }

    public function store(StaffUserRequest $request): RedirectResponse
    {
        $user = User::create([
            ...$request->staffAttributes(),
            // A long random password that nobody knows. The new staff member chooses their own
            // through the link in the welcome email, so the admin never sees it.
            'password' => Str::password(40),
            'is_active' => true,
        ]);

        ActivityLog::record('admin.user_created', "Created {$user->role->label()} account for {$user->email}", $user);

        if ($this->sendWelcomeEmail($user)) {
            return redirect()->route('admin.users.index')
                ->with('status', "Account created. {$user->name} has been emailed a link to set their password.");
        }

        return redirect()->route('admin.users.index')
            ->with('warning', "Account created, but the welcome email could not be sent. Ask {$user->name} to use \"Forgot your password?\" on the login page.");
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', $this->formOptions($user));
    }

    public function update(StaffUserRequest $request, User $user): RedirectResponse
    {
        $user->update($request->staffAttributes());

        ActivityLog::record('admin.user_updated', "Updated account for {$user->email}", $user);

        return redirect()->route('admin.users.edit', $user)->with('status', 'Changes saved.');
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $user->update(['is_active' => false]);
        ActivityLog::record('admin.user_deactivated', "Deactivated account for {$user->email}", $user);

        return back()->with('status', "{$user->name}'s account is deactivated. They are logged out on their next click and cannot log in.");
    }

    public function reactivate(User $user): RedirectResponse
    {
        $user->update(['is_active' => true]);
        ActivityLog::record('admin.user_reactivated', "Reactivated account for {$user->email}", $user);

        return back()->with('status', "{$user->name}'s account is active again.");
    }

    /** Emails the one-time "set your password" link. Returns false if the email could not be sent. */
    private function sendWelcomeEmail(User $user): bool
    {
        try {
            $user->notify(new StaffAccountCreated(Password::createToken($user)));

            return true;
        } catch (Throwable $e) {
            report($e); // the error is written to storage/logs/laravel.log

            return false;
        }
    }

    /** Everything the create and edit form needs. */
    private function formOptions(User $user): array
    {
        return [
            'user' => $user,
            // Civilians register themselves, so "Civilian" is only offered when editing an existing account.
            'roles' => $user->exists
                ? Role::cases()
                : array_values(array_filter(Role::cases(), fn (Role $role) => $role !== Role::Civilian)),
            'departments' => Department::with(['responseTeams' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get(),
            'districts' => Districts::names(),
        ];
    }
}
