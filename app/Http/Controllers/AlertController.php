<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A person's alerts and updates (C06): the history (FR-27, FR-28) and marking them as read.
 * They live in Laravel's notifications table, one row per person, so each person only ever
 * reaches their own: every query starts from $request->user()->notifications().
 */
class AlertController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('alerts.index', [
            'user' => $user,
            'notifications' => $user->notifications()->paginate(20), // newest first
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    public function markRead(Request $request, string $notification): RedirectResponse
    {
        // findOrFail on the person's own notifications: someone else's id is a 404.
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'All alerts are marked as read.');
    }
}
