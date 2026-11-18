<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Appearance;
use App\Http\Requests\Api\V1\CompleteTourRequest;
use App\Http\Requests\Api\V1\ReplaceCommunityRequest;
use App\Http\Requests\Api\V1\ReplacePasswordRequest;
use App\Http\Requests\Api\V1\UpdateAppearanceRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SecurityNotices;
use App\Services\UserSessions;
use Illuminate\Http\Response;

/**
 * @group Profile
 */
class ProfileController extends ApiController
{
    /**
     * Name, phone, and community. The email address is changed through
     * POST /profile/email, which confirms the new address first.
     */
    public function update(UpdateProfileRequest $request, ActivityLogger $activity): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();

        $user->fill($request->safe()->only(['name', 'phone', 'municipality_id', 'barangay_id']));
        $changed = array_keys($user->getDirty());
        $user->save();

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
     * Remember that the first-visit walkthrough of an area was finished or
     * skipped, so it is not offered again on any device. Repeats are harmless.
     */
    public function completeTour(CompleteTourRequest $request): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();
        $tour = $request->validated('tour');
        $tours = $user->completed_tours ?? [];

        if (! in_array($tour, $tours, true)) {
            $user->forceFill(['completed_tours' => [...$tours, $tour]])->save();
        }

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }

    /**
     * Change the password, or set a first one for an account that signs in
     * with Google (current_password is then not required). Every other
     * device is signed out; this one stays signed in.
     */
    public function replacePassword(ReplacePasswordRequest $request, ActivityLogger $activity, UserSessions $sessions, SecurityNotices $notices): Response
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $hadPassword = $user->hasPassword();

        $user->forceFill(['password' => $validated['password']])->save();
        $sessions->endOthers($request, $user);
        $activity->log($hadPassword ? 'user.password_changed' : 'user.password_set', $user, [], $user, $user->municipality_id);
        $notices->send($user, $hadPassword ? 'password_changed' : 'password_set');

        return response()->noContent();
    }
}
