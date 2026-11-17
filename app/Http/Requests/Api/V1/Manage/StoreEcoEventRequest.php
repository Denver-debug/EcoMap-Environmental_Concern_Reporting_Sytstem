<?php

namespace App\Http\Requests\Api\V1\Manage;

/**
 * Validates POST /manage/events.
 */
class StoreEcoEventRequest extends BaseEcoEventRequest
{
    /**
     * A new event must still be ahead.
     *
     * @return list<string>
     */
    protected function endsAtRules(): array
    {
        return ['required', 'date', 'after:starts_at', 'after:now'];
    }
}
