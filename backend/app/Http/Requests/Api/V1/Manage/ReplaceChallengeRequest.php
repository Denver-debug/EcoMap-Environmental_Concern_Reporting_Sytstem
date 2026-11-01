<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Models\Challenge;
use App\Models\User;

/**
 * Validates PUT /manage/challenges/{challenge}: the full definition.
 */
class ReplaceChallengeRequest extends BaseChallengeRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $challenge = $this->route('challenge');

        if (! $challenge instanceof Challenge || ! $user->can('update', $challenge)) {
            return false;
        }

        return parent::authorize();
    }

    /**
     * An existing challenge may already have ended.
     *
     * @return list<string>
     */
    protected function endsAtRules(): array
    {
        return ['required', 'date', 'after:starts_at'];
    }
}
