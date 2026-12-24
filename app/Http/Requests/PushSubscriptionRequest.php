<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A browser's push subscription (FR-30), as PushSubscription.toJSON() sends it:
 * { endpoint, keys: { p256dh, auth }, content_encoding }.
 */
class PushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // any logged-in person, for their own devices (auth on the route)
    }

    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:1024', 'url:https', $this->knownPushService(...)],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', Rule::in(['aes128gcm', 'aesgcm'])],
        ];
    }

    /**
     * DMEAS later sends a request to this address, so it must belong to a real browser push
     * service (Chrome, Firefox, Edge, Safari). Otherwise anyone could make the server send
     * requests to any address they like.
     */
    private function knownPushService(string $attribute, mixed $value, Closure $fail): void
    {
        $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));

        $known = collect(config('dmeas.push.services'))
            ->contains(fn (string $service) => $host === $service || str_ends_with($host, '.'.$service));

        if (! $known) {
            $fail('This browser\'s push service is not supported.');
        }
    }
}
