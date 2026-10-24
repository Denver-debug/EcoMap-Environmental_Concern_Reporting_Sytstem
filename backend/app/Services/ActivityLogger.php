<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the append-only audit trail. Callers pass only safe metadata:
 * never passwords, tokens, or other secrets.
 */
class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(
        string $action,
        ?Model $subject = null,
        array $properties = [],
        ?User $actor = null,
        ?int $municipalityId = null,
    ): ActivityLog {
        $actor ??= Auth::user();

        return ActivityLog::query()->create([
            'actor_id' => $actor instanceof User ? $actor->id : null,
            'municipality_id' => $municipalityId ?? $this->municipalityOf($subject),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    private function municipalityOf(?Model $subject): ?int
    {
        $municipalityId = $subject?->getAttribute('municipality_id');

        return is_numeric($municipalityId) ? (int) $municipalityId : null;
    }
}
