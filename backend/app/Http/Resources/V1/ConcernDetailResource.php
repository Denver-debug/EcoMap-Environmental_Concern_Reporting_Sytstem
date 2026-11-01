<?php

namespace App\Http\Resources\V1;

use App\Enums\ConcernStatus;
use App\Enums\ResponseVisibility;
use App\Models\ConcernAssignment;
use App\Models\ConcernEvidence;
use App\Models\ConcernResponse;
use App\Models\ConcernStatusHistory;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\Resolution;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Full report view. What each viewer sees is decided by the concern and
 * evidence policies: reporters see their report, public responses, and
 * resolution; MENRO personnel also see internal notes and assignments; only
 * administrators see reporter contact details.
 *
 * Expects the relations loaded by {@see self::RELATIONS}.
 *
 * @mixin EnvironmentalConcern
 */
class ConcernDetailResource extends ConcernSummaryResource
{
    /**
     * @var list<string>
     */
    public const RELATIONS = [
        'category', 'municipality:id,name', 'municipality.office', 'barangay:id,name', 'reporter', 'assignee', 'duplicateOf:id,reference,status',
        'evidence.response', 'statusHistories.changedBy:id,name', 'assignments.assignee:id,name',
        'assignments.assignedBy:id,name', 'responses.responder:id,name', 'resolutions.resolvedBy:id,name',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $personnel = $viewer->can('viewInternal', $this->resource);
        $canManage = $viewer->can('manage', $this->resource);
        $canRespond = $viewer->can('respond', $this->resource);

        return [
            ...parent::toArray($request),
            'description' => $this->description,
            'location_address' => $this->location_address,
            'location_source' => $this->location_source->value,
            'location_source_label' => $this->location_source->label(),
            'location_accuracy_m' => $this->location_accuracy_m,
            'office_name' => $this->municipality->office->name ?? 'MENRO '.$this->municipality->name,
            'duplicate_of' => $this->duplicateOf ? [
                'id' => $this->duplicateOf->id,
                'reference' => $this->duplicateOf->reference,
            ] : null,
            'reporter' => $personnel ? [
                'id' => $this->reporter->id,
                'name' => $this->reporter->name,
                'email' => $viewer->can('viewReporterContact', $this->resource) ? $this->reporter->email : null,
                'phone' => $viewer->can('viewReporterContact', $this->resource) ? $this->reporter->phone : null,
            ] : null,
            'assignee' => $personnel && $this->assignee ? ['id' => $this->assignee->id, 'name' => $this->assignee->name] : null,
            'evidence' => EvidenceResource::collection(
                $this->evidence
                    ->filter(fn (ConcernEvidence $evidence) => $personnel || $viewer->can('view', $evidence->setRelation('concern', $this->resource)))
                    ->values(),
            ),
            'timeline' => $this->statusHistories->map(fn (ConcernStatusHistory $history) => [
                'id' => $history->id,
                'from' => $history->from_status?->value,
                'to' => StatusPresenter::concern($history->to_status),
                'at' => $history->created_at->toIso8601String(),
                'note' => $history->note,
                'internal_note' => $personnel ? $history->internal_note : null,
                'actor' => $personnel ? $history->changedBy?->name : null,
            ])->values(),
            'current_assignment' => $personnel ? $this->presentAssignment($this->assignments->firstWhere('ended_at', null)) : null,
            'assignments' => $personnel
                ? $this->assignments->map(fn (ConcernAssignment $assignment) => $this->presentAssignment($assignment))->values()
                : [],
            'responses' => $this->responses
                ->filter(fn (ConcernResponse $response) => $personnel || $response->visibility === ResponseVisibility::Public)
                ->map(fn (ConcernResponse $response) => [
                    'id' => $response->id,
                    'notes' => $response->notes,
                    'visibility' => $response->visibility->value,
                    'responded_at' => $response->responded_at->toIso8601String(),
                    'responder' => $personnel ? $response->responder->name : null,
                ])->values(),
            'resolution' => $this->presentResolution($this->resolutions->firstWhere('superseded_at', null), $personnel),
            'previous_resolutions' => $personnel
                ? $this->resolutions->whereNotNull('superseded_at')->map(fn (Resolution $resolution) => $this->presentResolution($resolution, true))->values()
                : [],
            'points_awarded' => $this->reporter_id === $viewer->id || $personnel
                ? (int) EcoPointTransaction::query()
                    ->where('environmental_concern_id', $this->id)
                    ->where('user_id', $this->reporter_id)
                    ->sum('points')
                : null,
            'permissions' => [
                'can_manage' => $canManage,
                'can_respond' => $canRespond,
                'can_navigate' => $canManage || $canRespond,
                'actions' => $this->availableActions($canManage, $canRespond),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentAssignment(?ConcernAssignment $assignment): ?array
    {
        if ($assignment === null) {
            return null;
        }

        return [
            'id' => $assignment->id,
            'assignee' => ['id' => $assignment->assignee->id, 'name' => $assignment->assignee->name],
            'assigned_by' => $assignment->assignedBy?->name,
            'target_date' => $assignment->target_date?->toDateString(),
            'note' => $assignment->note,
            'assigned_at' => $assignment->assigned_at->toIso8601String(),
            'ended_at' => $assignment->ended_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentResolution(?Resolution $resolution, bool $personnel): ?array
    {
        if ($resolution === null) {
            return null;
        }

        return [
            'id' => $resolution->id,
            'description' => $resolution->description,
            'resolved_at' => $resolution->resolved_at->toIso8601String(),
            'superseded_at' => $resolution->superseded_at?->toIso8601String(),
            'resolved_by' => $personnel ? $resolution->resolvedBy->name : null,
        ];
    }

    /**
     * Workflow actions the viewer may take now. A hint for the interface;
     * the server re-validates every action.
     *
     * @return list<string>
     */
    private function availableActions(bool $canManage, bool $canRespond): array
    {
        $actions = [];

        if ($canManage) {
            $actions = match ($this->status) {
                ConcernStatus::Submitted => ['start_verification', 'reject', 'mark_duplicate'],
                ConcernStatus::UnderVerification => ['verify', 'reject', 'mark_duplicate'],
                ConcernStatus::Verified => ['assign'],
                ConcernStatus::Assigned, ConcernStatus::InProgress => ['reassign'],
                ConcernStatus::Resolved, ConcernStatus::Rejected, ConcernStatus::Duplicate => ['reopen'],
            };

            if (! in_array($this->status, [ConcernStatus::Resolved, ConcernStatus::Rejected, ConcernStatus::Duplicate], true)) {
                $actions[] = 'set_priority';
            }
        }

        if ($canRespond) {
            $actions = [...$actions, ...match ($this->status) {
                ConcernStatus::Assigned => ['record_response', 'start_work'],
                ConcernStatus::InProgress => ['record_response', 'resolve'],
                default => [],
            }];
        }

        return array_values(array_unique($actions));
    }
}
