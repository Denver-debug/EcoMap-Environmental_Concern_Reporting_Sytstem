<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Services\GoogleAccounts;
use App\Services\RecentAuthentication;
use App\Services\SecurityNotices;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * @group Profile
 *
 * Sign-in providers linked to the account. Linking happens through the
 * browser (Firebase popup, then POST /auth/google with intent=link); removing is an API call.
 */
class LinkedAccountController extends ApiController
{
    /**
     * Stop signing in with Google. Needs a recent confirmation, and a
     * password, so the account can still be opened afterwards.
     */
    public function destroyGoogle(Request $request, RecentAuthentication $confirmation, GoogleAccounts $accounts, SecurityNotices $notices): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();
        $confirmation->ensure($request);

        if ($user->google_id !== null) {
            if (! $user->hasPassword()) {
                throw ValidationException::withMessages([
                    'google' => 'Set a password first, so you can still sign in without Google.',
                ]);
            }

            $accounts->detach($user);
            $notices->send($user, 'google_unlinked');
        }

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }
}
