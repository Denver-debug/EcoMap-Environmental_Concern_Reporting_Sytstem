<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Appearance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReplacePasswordRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request, ActivityLogger $activity): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();

        $user->fill($request->safe()->only(['name', 'email', 'phone', 'municipality_id', 'barangay_id']));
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
    public function updateAppearance(Request $request): CurrentUserResource
    {
        $validated = $request->validate([
            'appearance' => ['present', 'nullable', Rule::enum(Appearance::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['appearance' => $validated['appearance']])->save();

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }

    public function replacePassword(ReplacePasswordRequest $request, ActivityLogger $activity): Response
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        $user->forceFill(['password' => $validated['password']])->save();
        $activity->log('user.password_changed', $user, [], $user, $user->municipality_id);

        return response()->noContent();
    }
}
