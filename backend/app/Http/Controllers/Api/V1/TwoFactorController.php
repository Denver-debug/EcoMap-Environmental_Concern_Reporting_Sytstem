<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\RecentAuthentication;
use App\Services\SecurityNotices;
use App\Services\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * @group Profile
 *
 * Two-factor authentication with an authenticator app. Setting it up:
 * POST /profile/two-factor (shows a QR code), then POST
 * /profile/two-factor/confirm with the app's first code, which returns
 * recovery codes once. Staff accounts must keep it on.
 */
class TwoFactorController extends ApiController
{
    /**
     * Whether two-factor is on, required, and how many recovery codes are left.
     */
    public function show(Request $request, TwoFactor $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'enabled' => $user->hasTwoFactorEnabled(),
            'required' => $twoFactor->requiredFor($user),
            'recovery_codes_remaining' => $user->hasTwoFactorEnabled() ? $twoFactor->remainingRecoveryCodes($user) : 0,
        ]]);
    }

    /**
     * Start setting up: a new secret, as a QR code and as text for manual
     * entry. Two-factor stays off until a code is confirmed.
     */
    public function store(Request $request, TwoFactor $twoFactor, RecentAuthentication $confirmation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $confirmation->ensure($request);

        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['code' => 'Two-factor authentication is already on. Turn it off first to use a new app.']);
        }

        return response()->json(['data' => $twoFactor->begin($user)], 201);
    }

    /**
     * Finish setting up with a code from the app. The recovery codes in
     * the answer are shown only this once.
     */
    public function confirm(Request $request, TwoFactor $twoFactor, ActivityLogger $activity, SecurityNotices $notices): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);

        /** @var User $user */
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['code' => 'Two-factor authentication is already on.']);
        }

        $codes = $twoFactor->confirm($user, $request->string('code')->toString());

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone and enter the newest code.']);
        }

        $activity->log('user.two_factor_enabled', $user, [], $user, $user->municipality_id);
        $notices->send($user, 'two_factor_enabled');

        return response()->json(['data' => ['enabled' => true, 'recovery_codes' => $codes]]);
    }

    /**
     * Turn two-factor off. Not allowed for staff while it is required.
     */
    public function destroy(Request $request, TwoFactor $twoFactor, RecentAuthentication $confirmation, ActivityLogger $activity, SecurityNotices $notices): Response
    {
        /** @var User $user */
        $user = $request->user();
        $confirmation->ensure($request);

        if ($twoFactor->requiredFor($user)) {
            throw ValidationException::withMessages(['two_factor' => 'Staff accounts must keep two-factor authentication on. To use a new phone, an administrator can reset it.']);
        }

        if ($user->hasTwoFactorEnabled()) {
            $twoFactor->disable($user);
            $activity->log('user.two_factor_disabled', $user, [], $user, $user->municipality_id);
            $notices->send($user, 'two_factor_disabled');
        } elseif ($user->two_factor_secret !== null) {
            // Setup that was never finished.
            $twoFactor->disable($user);
        }

        return response()->noContent();
    }

    /**
     * New recovery codes; the old ones stop working. Shown only this once.
     */
    public function regenerateRecoveryCodes(Request $request, TwoFactor $twoFactor, RecentAuthentication $confirmation, ActivityLogger $activity, SecurityNotices $notices): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $confirmation->ensure($request);

        if (! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['two_factor' => 'Turn on two-factor authentication first.']);
        }

        $codes = $twoFactor->regenerateRecoveryCodes($user);
        $activity->log('user.recovery_codes_regenerated', $user, [], $user, $user->municipality_id);
        $notices->send($user, 'recovery_codes_regenerated');

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }
}
