<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Step 1 of a password reset: email a reset link (FR-04). */
class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // Laravel creates a one-time token, saves it in password_reset_tokens and emails the link.
        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (TransportExceptionInterface $e) {
            // The mail server refused or could not be reached (for example a wrong MAIL_PASSWORD).
            // The details go to storage/logs/laravel.log; the person gets a clear message, not an error page.
            report($e);

            return back()->withInput()->withErrors([
                'email' => "We couldn't send the email just now. Please try again in a few minutes.",
            ]);
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()->withInput()->withErrors(['email' => __($status)]);
        }

        // The same message whether the email exists or not, so this form
        // cannot be used to find out who has an account (user enumeration).
        return back()->with('status', 'If an account exists for that email, we have sent a password reset link.');
    }
}
