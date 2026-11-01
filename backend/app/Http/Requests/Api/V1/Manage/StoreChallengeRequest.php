<?php

namespace App\Http\Requests\Api\V1\Manage;

/**
 * Validates POST /manage/challenges.
 */
class StoreChallengeRequest extends BaseChallengeRequest
{
    /**
     * A new challenge must still be running in the future.
     *
     * @return list<string>
     */
    protected function endsAtRules(): array
    {
        return ['required', 'date', 'after:starts_at', 'after:now'];
    }
}
