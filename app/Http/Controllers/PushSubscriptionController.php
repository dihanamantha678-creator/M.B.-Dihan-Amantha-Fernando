<?php

namespace App\Http\Controllers;

use App\Http\Requests\PushSubscriptionRequest;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Turning browser push on and off for one device (FR-30). The browser calls these from
 * resources/js/push.js and gets JSON back. Each person only ever touches their own devices:
 * everything goes through $request->user().
 *
 * The device's address (endpoint) is kept in the session too, so logging out can turn this
 * device off (TurnOffPushOnLogout). Then the next person to use a shared computer doesn't
 * get the previous person's alerts.
 */
class PushSubscriptionController extends Controller
{
    /** The "Turn on" button. On a shared device, this moves the device to the person who pressed it. */
    public function store(PushSubscriptionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $request->user()->updatePushSubscription(
            $data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], $data['content_encoding'] ?? 'aes128gcm'
        );
        $request->session()->put('push_endpoint', $data['endpoint']);
        ActivityLog::record('push.turned_on', 'Turned on alerts on a device');

        return response()->json(['on' => true]);
    }

    /**
     * On page load: is this device on for the person logged in now? It only refreshes a device
     * that is already theirs; it never turns push on, or takes a device from someone else.
     */
    public function check(PushSubscriptionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $mine = $user->pushSubscriptions()->where('endpoint', $data['endpoint'])->exists();

        if ($mine) {
            $user->updatePushSubscription(
                $data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], $data['content_encoding'] ?? 'aes128gcm'
            );
            $request->session()->put('push_endpoint', $data['endpoint']);
        }

        return response()->json(['on' => $mine]);
    }

    /** The "Turn off" button. */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);

        $request->user()->deletePushSubscription($data['endpoint']);
        $request->session()->forget('push_endpoint');
        ActivityLog::record('push.turned_off', 'Turned off alerts on a device');

        return response()->json(['on' => false]);
    }
}
