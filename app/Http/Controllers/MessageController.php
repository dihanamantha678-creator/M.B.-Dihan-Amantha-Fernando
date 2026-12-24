<?php

namespace App\Http\Controllers;

use App\Events\MessagePosted;
use App\Models\Incident;
use App\Notifications\IncidentMessagePosted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/** Messages in an incident's thread (C11, FR-60 and FR-63). */
class MessageController extends Controller
{
    public function store(Request $request, Incident $incident): RedirectResponse
    {
        // IncidentPolicy::postMessage: the people working on it, until it is closed or rejected.
        Gate::authorize('postMessage', $incident);

        // Its own error bag, so a problem here never shows up in the page's other forms.
        $data = $request->validateWithBag('message', [
            'body' => ['required', 'string', 'max:2000'],
        ], [
            'body.required' => 'Write a message first.',
            'body.max' => 'A message can be at most 2,000 characters.',
        ]);

        $message = $incident->messages()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        // Open pages of the thread show it at once (FR-63); everyone else working on the
        // incident gets it in their inbox, by email and as a push notification.
        MessagePosted::dispatch($message);
        Notification::send($message->audience(), new IncidentMessagePosted($message));

        // Back to the thread itself, so the new message is in view.
        return redirect()->to(route('incidents.show', $incident).'#messages');
    }
}
