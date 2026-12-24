<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Districts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Civilian self-registration (FR-01). Staff accounts are created by an admin (FR-07). */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', [
            'districts' => Districts::names(),
        ]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        // No GPS location? The district centre is used, so nearby alerts still reach this user.
        $data = $request->validatedWithLocation();

        // The role is always set here, never taken from the form, so nobody can register as an admin.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'],
            'district' => $data['district'],
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'role' => Role::Civilian,
        ]);

        Auth::login($user);
        $request->session()->regenerate();
        ActivityLog::record('auth.registered', "New civilian account: {$user->email}", $user);

        return redirect()->route('dashboard')->with('status', 'Welcome to DMEAS. Your account is ready.');
    }
}
