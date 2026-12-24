<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\ProfileUpdateRequest;
use App\Models\ActivityLog;
use App\Support\Districts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Every user's own profile, home location and password (FR-03). */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user()->load(['department', 'responseTeam']),
            'districts' => Districts::names(),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Only these fields can change here. Role, department and team are set by an admin (FR-07).
        $user->fill(Arr::only($request->validatedWithLocation(), [
            'name', 'email', 'phone', 'district', 'latitude', 'longitude',
        ]));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();
        ActivityLog::record('profile.updated', 'Updated profile and home location', $user);

        return redirect()->route('profile.edit')->with('status', 'Your profile has been saved.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        // Errors go in a separate "password" error bag so they show under the password form only.
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        // The 'hashed' cast on the User model hashes the new password before it is saved.
        $request->user()->update(['password' => $validated['password']]);
        ActivityLog::record('auth.password_changed', 'Changed password', $request->user());

        return redirect()->route('profile.edit')->with('status', 'Your password has been changed.');
    }
}
