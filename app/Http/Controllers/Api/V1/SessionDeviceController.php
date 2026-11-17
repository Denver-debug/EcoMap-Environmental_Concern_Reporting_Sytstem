<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\RecentAuthentication;
use App\Services\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * @group Profile
 *
 * Devices signed in to the account. Signing one out needs a recent
 * confirmation. Devices that chose "Keep me signed in" sign in again on
 * their next visit, except this one.
 */
class SessionDeviceController extends ApiController
{
    /**
     * Signed-in devices, most recently active first. `manageable` is false
     * when the server keeps sessions where they cannot be listed.
     */
    public function index(Request $request, UserSessions $sessions): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $sessions->list($request, $user),
            'meta' => ['manageable' => $sessions->manageable()],
        ]);
    }

    /**
     * Sign out one other device.
     */
    public function destroy(Request $request, string $session, UserSessions $sessions, RecentAuthentication $confirmation, ActivityLogger $activity): Response|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $confirmation->ensure($request);

        if (! $sessions->end($request, $user, $session)) {
            return $this->error('That device is not signed in, or it is this one. Use Sign out for this device.', 404);
        }

        $activity->log('user.session_ended', $user, [], $user, $user->municipality_id);

        return response()->noContent();
    }

    /**
     * Sign out every other device.
     */
    public function destroyOthers(Request $request, UserSessions $sessions, RecentAuthentication $confirmation, ActivityLogger $activity): Response
    {
        /** @var User $user */
        $user = $request->user();
        $confirmation->ensure($request);

        $sessions->endOthers($request, $user);
        $activity->log('user.sessions_ended', $user, [], $user, $user->municipality_id);

        return response()->noContent();
    }
}
