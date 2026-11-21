<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Models\Reward;
use App\Models\User;

/**
 * Validates PUT /manage/rewards/{reward}: the full definition.
 */
class ReplaceRewardRequest extends BaseRewardRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $reward = $this->route('reward');

        if (! $reward instanceof Reward || ! $user->can('update', $reward)) {
            return false;
        }

        return parent::authorize();
    }
}
