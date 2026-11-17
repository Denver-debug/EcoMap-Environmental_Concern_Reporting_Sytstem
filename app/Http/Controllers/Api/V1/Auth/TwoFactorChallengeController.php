<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\CurrentUserResource;
use App\Services\ActivityLogger;
use App\Services\SecurityNotices;
use App\Services\SignIn;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * @group Authentication
 *
 * @unauthenticated
 */
class TwoFactorChallengeController extends ApiController
{
    /**
     * Finish signing in with a code from the authenticator app, or with a
     * recovery code. Follows a sign-in that answered {"two_factor": true};
     * the code screen waits 5 minutes and allows 5 tries.
     *
     * @bodyParam code string A 6-digit code from the authenticator app. Example: 123456
     * @bodyParam recovery_code string One of the recovery codes, instead of an app code. Example: abcde-fghij
     */
    public function store(Request $request, SignIn $signIn, TwoFactor $twoFactor, ActivityLogger $activity, SecurityNotices $notices): CurrentUserResource
    {
        $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:10'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ]);

        $pending = $signIn->pending($request);

        if ($pending === null) {
            throw ValidationException::withMessages(['code' => 'Your sign-in took too long or was interrupted. Sign in again.']);
        }

        $user = $pending['user'];
        $usingRecoveryCode = ! $request->filled('code');

        $valid = $usingRecoveryCode
            ? $twoFactor->useRecoveryCode($user, $request->string('recovery_code')->toString())
            : $twoFactor->verify($user, $request->string('code')->toString());

        if (! $valid) {
            $signIn->failedAttempt($request);
            $activity->log('user.two_factor_failed', $user, [], null, $user->municipality_id);

            throw ValidationException::withMessages([
                $usingRecoveryCode ? 'recovery_code' : 'code' => $usingRecoveryCode
                    ? 'That recovery code is not right, or it was already used.'
                    : 'That code is not right. Enter the newest code from your authenticator app.',
            ]);
        }

        $signIn->forgetPending($request);
        $signIn->complete($request, $user, $pending['remember'], $pending['via'], twoFactor: true);

        if ($usingRecoveryCode) {
            $activity->log('user.recovery_code_used', $user, ['remaining' => $twoFactor->remainingRecoveryCodes($user)], $user, $user->municipality_id);
            $notices->send($user, 'recovery_code_used');
        }

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }
}
