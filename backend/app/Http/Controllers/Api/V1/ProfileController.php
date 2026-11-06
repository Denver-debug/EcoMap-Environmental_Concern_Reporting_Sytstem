<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Appearance;
use App\Http\Requests\Api\V1\ReplaceCommunityRequest;
use App\Http\Requests\Api\V1\ReplacePasswordRequest;
use App\Http\Requests\Api\V1\UpdateAppearanceRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Response;

/**
 * @group Profile
 */
class ProfileController extends ApiController
{
    /**
     * Changing the email address asks the user to confirm the new one.
     */
    public function update(UpdateProfileRequest $request, ActivityLogger $activity): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();

        $user->fill($request->safe()->only(['name', 'email', 'phone', 'municipality_id', 'barangay_id']));
        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $changed = array_values(array_diff(array_keys($user->getDirty()), ['email_verified_at']));
        $user->save();

        if ($emailChanged) {
            defer(fn () => $user->sendEmailVerificationNotification());
        }

        if ($changed !== []) {
            $activity->log('user.profile_updated', $user, ['fields' => $changed], $user, $user->municipality_id);
        }

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }

    /**
     * Set where a resident reports from: required once after signing up
     * with Google, and available later to move to another municipality.
     */
    public function replaceCommunity(ReplaceCommunityRequest $request, ActivityLogger $activity): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();

        $user->fill([
            ...$request->safe()->only(['name', 'phone']),
            'municipality_id' => $request->integer('municipality_id'),
            'barangay_id' => $request->filled('barangay_id') ? $request->integer('barangay_id') : null,
        ]);
        $changed = array_keys($user->getDirty());
        $user->save();

        if ($changed !== []) {
            $activity->log('user.profile_updated', $user, ['fields' => $changed], $user, $user->municipality_id);
        }

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }

    /**
     * Light, dark, or system appearance; null returns to the platform default.
     */
    public function updateAppearance(UpdateAppearanceRequest $request): CurrentUserResource
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['appearance' => $validated['appearance']])->save();

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }

    /**
     * Change the password, or set a first one for an account that signs in
     * with Google (current_password is then not required).
     */
    public function replacePassword(ReplacePasswordRequest $request, ActivityLogger $activity): Response
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $hadPassword = $user->hasPassword();

        $user->forceFill(['password' => $validated['password']])->save();
        $activity->log($hadPassword ? 'user.password_changed' : 'user.password_set', $user, [], $user, $user->municipality_id);

        return response()->noContent();
    }
}
