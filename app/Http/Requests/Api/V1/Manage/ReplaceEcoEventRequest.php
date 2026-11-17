<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Models\EcoEvent;
use App\Models\User;

/**
 * Validates PUT /manage/events/{event}: the full definition.
 */
class ReplaceEcoEventRequest extends BaseEcoEventRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $event = $this->route('event');

        if (! $event instanceof EcoEvent || ! $user->can('update', $event)) {
            return false;
        }

        return parent::authorize();
    }

    /**
     * The service decides whether a past event may still change.
     *
     * @return list<string>
     */
    protected function endsAtRules(): array
    {
        return ['required', 'date', 'after:starts_at'];
    }
}
