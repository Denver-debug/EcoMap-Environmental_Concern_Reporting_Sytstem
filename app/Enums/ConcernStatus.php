<?php

namespace App\Enums;

enum ConcernStatus: string
{
    case Submitted = 'submitted';
    case UnderVerification = 'under_verification';
    case Verified = 'verified';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Rejected = 'rejected';
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::UnderVerification => 'Under Verification',
            self::Verified => 'Verified',
            self::Assigned => 'Assigned',
            self::InProgress => 'In Progress',
            self::Resolved => 'Resolved',
            self::Rejected => 'Rejected',
            self::Duplicate => 'Duplicate',
        };
    }

    /**
     * Statuses this status may move to through the regular workflow.
     * Reopening (Resolved/Rejected/Duplicate) is handled separately because it
     * requires an administrator.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::UnderVerification, self::Rejected, self::Duplicate],
            self::UnderVerification => [self::Verified, self::Rejected, self::Duplicate],
            self::Verified => [self::Assigned],
            self::Assigned => [self::InProgress],
            self::InProgress => [self::Resolved],
            self::Resolved, self::Rejected, self::Duplicate => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * The status a closed report returns to when an administrator reopens it.
     */
    public function reopensTo(): ?self
    {
        return match ($this) {
            self::Resolved => self::InProgress,
            self::Rejected, self::Duplicate => self::UnderVerification,
            default => null,
        };
    }

    /**
     * Colour group used by the map legend and status badges.
     */
    public function group(): string
    {
        return match ($this) {
            self::Submitted, self::UnderVerification => 'pending',
            self::Verified, self::Assigned, self::InProgress => 'active',
            self::Resolved => 'resolved',
            self::Rejected, self::Duplicate => 'closed',
        };
    }

    /**
     * Whether other community members may see the report on the public map.
     */
    public function isPublic(): bool
    {
        return in_array($this, self::publicStatuses(), true);
    }

    /**
     * @return list<self>
     */
    public static function publicStatuses(): array
    {
        return [self::Verified, self::Assigned, self::InProgress, self::Resolved];
    }

    /**
     * @return list<self>
     */
    public static function pendingVerification(): array
    {
        return [self::Submitted, self::UnderVerification];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
