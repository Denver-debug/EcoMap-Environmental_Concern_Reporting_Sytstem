<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * @group Authentication
 */
class EmailVerificationController extends ApiController
{
    /**
     * Confirm an email address with the signed link from the verification
     * email. Works without signing in, so the link can be opened on another
     * device; verifying twice is harmless.
     *
     * @unauthenticated
     */
    public function verify(Request $request, string $id, string $hash, ActivityLogger $activity): JsonResponse
    {
        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->notAuthorized('This verification link is invalid.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
            $activity->log('user.email_verified', $user, [], $user, $user->municipality_id);
        }

        return $this->ok('Your email address is verified.', ['email_verified' => true]);
    }

    /**
     * Email a new verification link to the signed-in user.
     */
    public function send(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->ok('Your email address is already verified.', ['email_verified' => true]);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $exception) {
            // The mail server is down or refused the message (for example a daily sending limit).
            report($exception);

            return $this->error('We could not send the email right now. Try again in a few minutes.', 503);
        }

        return $this->success('Verification link sent. Check your inbox.', ['email_verified' => false], 202);
    }
}
