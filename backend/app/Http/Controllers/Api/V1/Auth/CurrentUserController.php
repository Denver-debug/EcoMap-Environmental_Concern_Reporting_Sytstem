<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @group Authentication
 */
class CurrentUserController extends ApiController
{
    public function show(Request $request): CurrentUserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }
}
