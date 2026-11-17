<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\RequestEmailChangeRequest;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Services\ActivityLogger;
use App\Services\PasswordResetCodes;
use App\Services\SecurityNotices;
use App\Services\UserSessions;
use App\Support\FrontendLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * @group Profile
 *
 * Moving an account to another email address. The new address must
 * confirm through an emailed link before the account uses it, and the old
 * address is told once it has.
 */
class EmailChangeController extends ApiController
{
    /**
     * Ask to change the email address. A link is sent to the new address;
     * until it is opened the account keeps signing in with the current one.
     * Asking again replaces the earlier request.
     */
    public function store(RequestEmailChangeRequest $request, ActivityLogger $activity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $email = $request->string('email')->toString();

        $user->forceFill(['pending_email' => $email])->save();
        $activity->log('user.email_change_requested', $user, ['to' => $email], $user, $user->municipality_id);

        $minutes = (int) config('auth.verification.expire', 1440);
        $url = FrontendLinks::signed(
            'api.auth.email.change.confirm',
            ['id' => $user->id, 'hash' => sha1($email)],
            $minutes,
            "/confirm-email-change/{$user->id}/".sha1($email),
        );

        try {
            Notification::route('mail', $email)->notify(new ConfirmNewEmail($url, $user->name, $minutes));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return $this->error('We could not send the email right now. Try again in a few minutes.', 503);
        }

        return $this->success(
            "We sent a link to {$email}. Your email address changes once you open it.",
            new CurrentUserResource($user->load(CurrentUserResource::RELATIONS)),
            202,
        );
    }

    /**
     * Cancel a pending email change; the link already sent stops working.
     */
    public function destroy(Request $request, ActivityLogger $activity): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->pending_email !== null) {
            $user->forceFill(['pending_email' => null])->save();
            $activity->log('user.email_change_cancelled', $user, [], $user, $user->municipality_id);
        }

        return response()->noContent();
    }

    /**
     * Confirm the new address with the signed link from the email. Works
     * without signing in, so the link can be opened on any device. Other
     * devices are signed out, and the previous address is told.
     *
     * @unauthenticated
     */
    public function confirm(
        Request $request,
        string $id,
        string $hash,
        ActivityLogger $activity,
        UserSessions $sessions,
        SecurityNotices $notices,
        PasswordResetCodes $codes,
    ): JsonResponse {
        $user = User::query()->find($id);
        $pending = $user?->pending_email;

        // A newer request, or a cancelled one, makes older links stop working.
        if ($user === null || $pending === null || ! hash_equals(sha1($pending), $hash)) {
            return $this->notAuthorized('This link is invalid or was replaced by a newer one. Ask for a new link from your account settings.');
        }

        if (User::query()->where('email', $pending)->whereKeyNot($user->id)->exists()) {
            $user->forceFill(['pending_email' => null])->save();

            return $this->error('Another account started using this address. Choose a different one from your account settings.', 422, [
                'email' => ['Another account started using this address.'],
            ]);
        }

        $previous = $user->email;
        $user->forceFill([
            'email' => $pending,
            'pending_email' => null,
            'email_verified_at' => now(),
        ])->save();

        // Reset codes went to the old address; they must not open the account any more.
        $codes->forgetAddress($previous);

        if ($request->user()?->is($user)) {
            $sessions->endOthers($request, $user);
        } else {
            $sessions->endAll($user);
        }

        $activity->log('user.email_changed', $user, ['from' => $previous, 'to' => $pending], $user, $user->municipality_id);
        $notices->sendToAddress($previous, $user, 'email_changed', $pending);

        return $this->ok('Your email address is changed. Sign in with the new address from now on.', ['email' => $pending]);
    }
}
