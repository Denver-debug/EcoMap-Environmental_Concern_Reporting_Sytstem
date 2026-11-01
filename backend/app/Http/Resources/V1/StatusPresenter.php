<?php

namespace App\Http\Resources\V1;

use App\Enums\ChallengeStatus;
use App\Enums\ConcernStatus;

/**
 * Consistent JSON shape for status values so every screen shows the same
 * label and colour group.
 */
final class StatusPresenter
{
    /**
     * @return array{value: string, label: string, group: string}
     */
    public static function concern(ConcernStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label(), 'group' => $status->group()];
    }

    /**
     * @return array{value: string, label: string}
     */
    public static function challenge(ChallengeStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label()];
    }
}
