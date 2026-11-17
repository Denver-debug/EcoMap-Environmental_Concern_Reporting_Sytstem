<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\AcceptInvitationRequest;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\RecentAuthentication;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * @group Authentication
 *
 * @unauthenticated
 *
 * Accepting an account an administrator created. The emailed link opens
 * the frontend, which calls these with the link's signature.
 */
class InvitationController extends ApiController
{
    /**
     * Who the invitation is for, so the page can greet them.
     */
    public function show(string $id, string $hash): JsonResponse
    {
        $user = $this->invited($id, $hash);

        if ($user === null) {
            return $this->notAuthorized('This invitation link is invalid.');
        }

        return response()->json(['data' => [
            'name' => $user->name,
            'email' => $user->email,
            // Already accepted: the page offers to sign in instead.
            'accepted' => $user->hasPassword(),
        ]]);
    }

    /**
     * Choose a password, which confirms the address and signs the person in.
     * Works once: after a password is set the link stops working.
     */
    public function accept(AcceptInvitationRequest $request, string $id, string $hash, ActivityLogger $activity, RecentAuthentication $confirmation): JsonResponse
    {
        $user = $this->invited($id, $hash);

        if ($user === null) {
            return $this->notAuthorized('This invitation link is invalid.');
        }

        if ($user->hasPassword()) {
            return $this->notAuthorized('This invitation was already accepted. Sign in with your password, or reset it if you forgot it.');
        }

        if (! $user->isActive()) {
            return $this->notAuthorized('This account is suspended. Contact your MENRO office.');
        }

        $user->forceFill([
            'password' => $request->validated('password'),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'last_login_at' => now(),
        ])->save();

        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $confirmation->confirm($request);
        $activity->log('user.invitation_accepted', $user, [], $user, $user->municipality_id);

        return (new CurrentUserResource($user->load(CurrentUserResource::RELATIONS)))->response();
    }

    /**
     * The account the link was made for; a changed address invalidates it.
     */
    private function invited(string $id, string $hash): ?User
    {
        $user = User::query()->find($id);

        return $user !== null && hash_equals(sha1($user->email), $hash) ? $user : null;
    }
}
