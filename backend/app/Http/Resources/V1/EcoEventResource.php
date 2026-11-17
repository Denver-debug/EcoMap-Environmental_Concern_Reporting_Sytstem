<?php

namespace App\Http\Resources\V1;

use App\Enums\EcoEventStatus;
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EcoEvent
 */
class EcoEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $canManage = $viewer instanceof User && $viewer->can('update', $this->resource);
        $canCheckIn = $viewer instanceof User && $viewer->can('checkIn', $this->resource);
        $registered = isset($this->registrations_count) ? (int) $this->registrations_count : null;
        $attended = isset($this->attended_count) ? (int) $this->getAttribute('attended_count') : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'phase' => $this->phase(),
            'municipality_id' => $this->municipality_id,
            'municipality' => $this->whenLoaded('municipality', fn () => [
                'id' => $this->municipality->id,
                'name' => $this->municipality->name,
                'timezone' => $this->municipality->timezone,
            ]),
            'barangay' => $this->whenLoaded('barangay', fn () => $this->barangay ? ['id' => $this->barangay->id, 'name' => $this->barangay->name] : null),
            'location_name' => $this->location_name,
            'location' => $this->location(),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'capacity' => $this->capacity,
            'points' => $this->points,
            'what_to_bring' => $this->what_to_bring,
            'cancellation_reason' => $this->cancellation_reason,
            'is_demo' => $this->is_demo,
            'registration_open' => $this->acceptsRegistrations() && ($this->capacity === null || $registered === null || $registered < $this->capacity),
            'check_in_open' => $this->checkInOpen(),
            'check_in_opens_at' => $this->checkInOpensAt()->toIso8601String(),
            'check_in_closes_at' => $this->checkInClosesAt()->toIso8601String(),
            'registrations_count' => $this->when($registered !== null, $registered),
            'attended_count' => $this->when($attended !== null, $attended),
            'spots_left' => $this->when($registered !== null && $this->capacity !== null, fn () => max(0, (int) $this->capacity - (int) $registered)),
            'my_registration' => $this->when(
                $this->relationLoaded('registrations') && $viewer instanceof User,
                fn () => $this->presentRegistration($this->registrations->firstWhere('user_id', $viewer?->id)),
            ),
            'published_at' => $this->published_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_by' => $this->when($canManage, fn () => $this->createdBy?->name),
            'updated_by' => $this->when($canManage, fn () => $this->updatedBy?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'permissions' => [
                'can_manage' => $canManage,
                'can_edit' => $canManage && $this->editable(),
                'can_check_in' => $canCheckIn && $this->status === EcoEventStatus::Published,
                'actions' => $canManage ? $this->availableActions($attended) : [],
            ],
        ];
    }

    /**
     * The viewer's own registration, including the ticket code they show at
     * the event. Never sent for anyone else's registration.
     *
     * @return array<string, mixed>|null
     */
    private function presentRegistration(?EcoEventRegistration $registration): ?array
    {
        if ($registration === null) {
            return null;
        }

        return [
            'id' => $registration->id,
            'ticket_code' => $registration->ticket_code,
            'registered_at' => $registration->registered_at->toIso8601String(),
            'checked_in_at' => $registration->checked_in_at?->toIso8601String(),
        ];
    }

    private function editable(): bool
    {
        return match ($this->status) {
            EcoEventStatus::Draft => true,
            EcoEventStatus::Published => ! $this->hasEnded(),
            EcoEventStatus::Cancelled => false,
        };
    }

    /**
     * @return list<string>
     */
    private function availableActions(?int $attended): array
    {
        return match ($this->status) {
            EcoEventStatus::Draft => ['publish', 'cancel'],
            EcoEventStatus::Published => ! $this->hasEnded() && ($attended ?? 0) === 0 ? ['cancel'] : [],
            EcoEventStatus::Cancelled => [],
        };
    }
}
