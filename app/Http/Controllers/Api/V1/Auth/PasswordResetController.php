<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PasswordResetCodes;
use App\Services\SecurityNotices;
use App\Services\UserSessions;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * @group Authentication
 *
 * @unauthenticated
 */
class PasswordResetController extends ApiController
{
    /**
     * Email a six-digit code for choosing a new password. The answer is the
     * same whether or not an account uses the address, and the email is
     * sent after the response, so neither the message nor the timing
     * reveals who has an account. Asking again within a minute does not
     * send another code.
     */
    public function sendCode(ForgotPasswordRequest $request, PasswordResetCodes $codes): JsonResponse
    {
        $email = $request->string('email')->lower()->toString();

        defer(function () use ($email, $codes) {
            $user = User::query()->where('email', $email)->first();

            if ($user?->isActive()) {
                $codes->send($user);
            }
        });

        return $this->ok('If an account uses that email address, we sent it a code to reset the password.');
    }

    /**
     * Choose a new password with the emailed code. A code allows five
     * guesses and works for 60 minutes. Every other session of the account
     * is signed out; the user then signs in with the new password.
     */
    public function reset(ResetPasswordRequest $request, PasswordResetCodes $codes, ActivityLogger $activity, UserSessions $sessions, SecurityNotices $notices): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email')->lower()->toString())->first();

        // One message for every failure, so it never reveals who has an account.
        if ($user === null || ! $codes->check($user, $request->string('code')->toString())) {
            throw ValidationException::withMessages([
                'code' => 'This code is incorrect or has expired. Check the latest email, or send a new code.',
            ]);
        }

        $codes->forget($user);

        $user->forceFill(['password' => $request->validated('password')]);

        // The emailed code proves the user reads this mailbox.
        if (! $user->hasVerifiedEmail()) {
            $user->email_verified_at = now();
        }

        $user->save();
        $sessions->endAll($user);

        event(new PasswordReset($user));
        $activity->log('user.password_reset', $user, [], $user, $user->municipality_id);
        $notices->send($user, 'password_reset');

        return $this->ok('Your password has been reset. Sign in with your new password.');
    }
}
