<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\IncidentMedia;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sends one evidence file to the browser (NFR-07).
 * The files live in storage/app/private, which has no public web address,
 * so this controller is the only way to see them, and it checks who is asking first.
 */
class IncidentMediaController extends Controller
{
    public function __invoke(Incident $incident, IncidentMedia $media): BinaryFileResponse
    {
        // Same rule as the report page: the reporter and officers only.
        Gate::authorize('view', $incident);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($media->path), 404);

        // response()->file() supports "range" requests, so a video can be skipped forward.
        return response()->file($disk->path($media->path), [
            'Content-Type' => $media->mime_type,
            'X-Content-Type-Options' => 'nosniff', // the browser must trust our type, not guess
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
