<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\PushNotifications;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * @group Notifications
 *
 * Push notifications on this browser or installed app. The SPA subscribes
 * through the browser's Push API and registers the result here; every
 * in-app notification is then also pushed to it.
 */
class PushSubscriptionController extends ApiController
{
    /**
     * Whether push is available and the VAPID public key browsers subscribe
     * with. `public_key` is null when the server has push turned off.
     */
    public function key(PushNotifications $push): JsonResponse
    {
        return response()->json(['data' => ['enabled' => $push->enabled(), 'public_key' => $push->publicKey()]]);
    }

    /**
     * Register this device. Re-registering an endpoint updates it, and moves
     * it to the signed-in account if another account used this browser.
     */
    public function store(Request $request, PushNotifications $push): JsonResponse
    {
        abort_unless($push->enabled(), 404, 'Push notifications are not available.');

        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:2048', function (string $attribute, string $value, Closure $fail) {
                if (! PushNotifications::allowedEndpoint($value)) {
                    $fail('This browser\'s push service is not supported.');
                }
            }],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $hash = PushSubscription::hashEndpoint($validated['endpoint']);
        $subscription = PushSubscription::query()->where('endpoint_hash', $hash)->firstOrNew();
        $subscription->endpoint_hash = $hash;
        $subscription->user_id = $user->id;
        $subscription->fill([
            'endpoint' => $validated['endpoint'],
            'public_key' => $validated['keys']['p256dh'],
            'auth_token' => $validated['keys']['auth'],
            'content_encoding' => $validated['content_encoding'] ?? 'aes128gcm',
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
        $subscription->save();

        return response()->json(['data' => ['id' => $subscription->id]], $subscription->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Unregister this device: when push is turned off, or before signing out.
     */
    public function destroy(Request $request): Response
    {
        $validated = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);

        /** @var User $user */
        $user = $request->user();

        $user->pushSubscriptions()->where('endpoint_hash', PushSubscription::hashEndpoint($validated['endpoint']))->delete();

        return response()->noContent();
    }
}
