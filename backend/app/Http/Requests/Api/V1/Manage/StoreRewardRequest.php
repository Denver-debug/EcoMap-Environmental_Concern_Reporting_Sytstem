<?php

namespace App\Http\Requests\Api\V1\Manage;

/**
 * Validates POST /manage/rewards.
 */
class StoreRewardRequest extends BaseRewardRequest
{
    /**
     * A new reward cannot already be over.
     *
     * @return list<string>
     */
    protected function availableUntilRules(): array
    {
        return ['nullable', 'date', 'after:now'];
    }
}
