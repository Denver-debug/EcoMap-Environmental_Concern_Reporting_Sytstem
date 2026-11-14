<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\RoleSlug;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\RecentAuthentication;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * @group Authentication
 *
 * @unauthenticated
 */
class RegisterController extends ApiController
{
    /**
     * Register a community account and sign it in. A link to confirm the
     * email address is sent after the response, so a mail server outage
     * cannot fail a registration that was already saved.
     */
    public function __invoke(RegisterRequest $request, ActivityLogger $activity, RecentAuthentication $confirmation): JsonResponse
    {
        $user = DB::transaction(function () use ($request, $activity) {
            $user = User::query()->create($request->safe()->only(['name', 'email', 'phone', 'password', 'municipality_id', 'barangay_id']));
            $user->assignRole(RoleSlug::Community);

            $activity->log('user.registered', $user, [], $user, $user->municipality_id);

            return $user;
        });

        defer(fn () => event(new Registered($user)));

        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $confirmation->confirm($request);

        $user->load(CurrentUserResource::RELATIONS);

        return (new CurrentUserResource($user))->response()->setStatusCode(201);
    }
}
