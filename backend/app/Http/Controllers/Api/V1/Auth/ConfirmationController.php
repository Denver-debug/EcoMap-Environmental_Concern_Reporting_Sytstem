<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\ConfirmIdentityRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\RecentAuthentication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Authentication
 *
 * Step-up confirmation. Sensitive actions (email address, linked Google
 * account, two-factor, signed-in devices, accounts, roles, platform
 * settings) answer 423 unless the user signed in or confirmed within the
 * last auth.password_timeout seconds (15 minutes by default).
 */
class ConfirmationController extends ApiController
{
    /**
     * Whether the session is confirmed for sensitive actions: 200 with the
     * seconds remaining, or 423 when the user must confirm first.
     */
    public function show(Request $request, RecentAuthentication $confirmation): JsonResponse
    {
        $confirmation->ensure($request);

        return response()->json(['data' => ['confirmed' => true, 'expires_in' => $confirmation->remaining($request)]]);
    }

    /**
     * Confirm it is you with your password. Accounts without a password
     * confirm by signing in with Google again (/oauth/google/redirect?intent=confirm).
     */
    public function store(ConfirmIdentityRequest $request, RecentAuthentication $confirmation, ActivityLogger $activity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $confirmation->confirm($request);
        $activity->log('user.identity_confirmed', $user, [], $user, $user->municipality_id);

        return response()->json(['data' => ['confirmed' => true, 'expires_in' => $confirmation->remaining($request)]]);
    }
}
