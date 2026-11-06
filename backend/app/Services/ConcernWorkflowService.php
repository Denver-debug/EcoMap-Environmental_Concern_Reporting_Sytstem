<?php

namespace App\Services;

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Enums\EvidencePurpose;
use App\Enums\FollowUpOutcome;
use App\Enums\ResponseVisibility;
use App\Enums\RoleSlug;
use App\Events\ConcernStatusChanged;
use App\Models\ConcernAssignment;
use App\Models\ConcernFollowUp;
use App\Models\ConcernResponse;
use App\Models\ConcernStatusHistory;
use App\Models\EnvironmentalConcern;
use App\Models\Resolution;
use App\Models\User;
use App\Notifications\ConcernAssigned;
use App\Notifications\ConcernFollowUpAnswered;
use App\Notifications\ConcernFollowUpRequested;
use App\Notifications\ConcernResponsePosted;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Every change to a report's lifecycle goes through this service. Each
 * operation runs in one transaction that locks the report, validates the
 * transition, writes the history, keeps the denormalized status columns in
 * sync, and dispatches {@see ConcernStatusChanged} for points, challenge
 * progress, and notifications.
 *
 * The optional $at arguments exist for backdated demonstration seeding.
 */
class ConcernWorkflowService
{
    public function __construct(
        private readonly EvidenceStorage $evidence,
        private readonly ActivityLogger $activity,
        private readonly OfficeDirectory $offices,
    ) {}

    /**
     * @param  array{municipality_id: int, barangay_id?: int|null, concern_category_id: int, description: string, location_description?: string|null, location_address?: string|null, latitude: float|string, longitude: float|string, location_source?: string, location_accuracy_m?: int|null, is_demo?: bool}  $data
     * @param  array<int, UploadedFile>  $photos
     */
    public function submit(User $reporter, array $data, array $photos = [], ?CarbonInterface $at = null): EnvironmentalConcern
    {
        $at = $this->moment($at);

        return $this->withEvidence(function () use ($reporter, $data, $photos, $at) {
            $concern = new EnvironmentalConcern([
                'municipality_id' => $data['municipality_id'],
                'barangay_id' => $data['barangay_id'] ?? null,
                'concern_category_id' => $data['concern_category_id'],
                'description' => $data['description'],
                'location_description' => $data['location_description'] ?? null,
                'location_address' => $data['location_address'] ?? null,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'location_source' => $data['location_source'] ?? 'manual',
                'location_accuracy_m' => $data['location_accuracy_m'] ?? null,
                'submitted_at' => $at,
            ]);
            $concern->forceFill([
                'reporter_id' => $reporter->id,
                'status' => ConcernStatus::Submitted,
                'is_demo' => $data['is_demo'] ?? false,
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();

            $concern->forceFill(['reference' => EnvironmentalConcern::referenceFor($concern->id, $at)])->save();

            $this->evidence->storeMany($concern, $photos, $reporter, EvidencePurpose::Report);
            $this->recordHistory($concern, null, ConcernStatus::Submitted, $reporter, null, null, $at);
            $this->activity->log('concern.submitted', $concern, ['reference' => $concern->reference], $reporter);

            ConcernStatusChanged::dispatch($concern, null, ConcernStatus::Submitted, $reporter, null, $at);

            return $concern;
        });
    }

    /**
     * Move a report along the verification workflow. Assignment and
     * resolution have dedicated methods because they record extra data.
     */
    public function transition(
        EnvironmentalConcern $concern,
        ConcernStatus $to,
        User $actor,
        ?string $note = null,
        ?string $internalNote = null,
        ?EnvironmentalConcern $duplicateOf = null,
        ?CarbonInterface $at = null,
    ): EnvironmentalConcern {
        if ($to === ConcernStatus::Assigned || $to === ConcernStatus::Resolved || $to === ConcernStatus::Submitted) {
            throw ValidationException::withMessages([
                'status' => 'Use the assignment or resolution action to move a report to '.$to->label().'.',
            ]);
        }

        $at = $this->moment($at);

        return DB::transaction(function () use ($concern, $to, $actor, $note, $internalNote, $duplicateOf, $at) {
            $concern = $this->lock($concern);
            $from = $concern->status;

            $this->ensureTransition($from, $to);

            // Starting work earns nothing; every other change here decides rewards.
            if ($to !== ConcernStatus::InProgress) {
                $this->ensureIndependentReviewer($concern, $actor);
            }

            $attributes = ['status' => $to, 'updated_at' => $at];

            if ($to === ConcernStatus::Rejected && blank($note)) {
                throw ValidationException::withMessages(['note' => 'Give the reporter a reason for rejecting the report.']);
            }

            if ($to === ConcernStatus::Duplicate) {
                $attributes['duplicate_of_id'] = $this->validDuplicateTarget($concern, $duplicateOf)->id;
            }

            if ($to === ConcernStatus::Verified) {
                $attributes['verified_at'] = $at;
            }

            $concern->forceFill($attributes)->save();

            $this->recordHistory($concern, $from, $to, $actor, $note, $internalNote, $at);
            $this->activity->log('concern.status_changed', $concern, ['from' => $from->value, 'to' => $to->value], $actor);

            ConcernStatusChanged::dispatch($concern, $from, $to, $actor, $note, $at);

            return $concern;
        });
    }

    /**
     * Assign (or reassign) a verified report to MENRO personnel of the same
     * office. The first assignment moves the report to Assigned.
     */
    public function assign(
        EnvironmentalConcern $concern,
        User $assignee,
        User $actor,
        ?CarbonInterface $targetDate = null,
        ?string $note = null,
        ?CarbonInterface $at = null,
    ): EnvironmentalConcern {
        $at = $this->moment($at);

        return DB::transaction(function () use ($concern, $assignee, $actor, $targetDate, $note, $at) {
            $concern = $this->lock($concern);
            $from = $concern->status;

            if (! in_array($from, [ConcernStatus::Verified, ConcernStatus::Assigned, ConcernStatus::InProgress], true)) {
                throw ValidationException::withMessages(['assigned_to_id' => 'Only verified reports can be assigned.']);
            }

            if (! $assignee->isActive()
                || ! in_array($concern->municipality_id, $assignee->officeMunicipalityIdsFor(RoleSlug::MenroStaff, RoleSlug::MenroAdmin), true)) {
                throw ValidationException::withMessages(['assigned_to_id' => 'Choose an active staff member of this MENRO office.']);
            }

            if ($from !== ConcernStatus::Verified && $concern->assigned_to_id === $assignee->id) {
                throw ValidationException::withMessages(['assigned_to_id' => 'The report is already assigned to this staff member.']);
            }

            ConcernAssignment::query()
                ->where('environmental_concern_id', $concern->id)
                ->whereNull('ended_at')
                ->update(['ended_at' => $at]);

            ConcernAssignment::query()->create([
                'environmental_concern_id' => $concern->id,
                'assigned_to_id' => $assignee->id,
                'assigned_by_id' => $actor->id,
                'target_date' => $targetDate?->toDateString(),
                'note' => $note,
                'assigned_at' => $at,
            ]);

            $to = $from === ConcernStatus::Verified ? ConcernStatus::Assigned : $from;
            $concern->forceFill(['assigned_to_id' => $assignee->id, 'status' => $to, 'updated_at' => $at])->save();

            $assignee->notify(new ConcernAssigned($concern, $actor, $targetDate));

            if ($to !== $from) {
                $this->recordHistory($concern, $from, $to, $actor, null, $note, $at);
                $this->activity->log('concern.assigned', $concern, ['assigned_to_id' => $assignee->id], $actor);
                ConcernStatusChanged::dispatch($concern, $from, $to, $actor, null, $at);
            } else {
                $this->activity->log('concern.reassigned', $concern, ['assigned_to_id' => $assignee->id], $actor);
            }

            return $concern;
        });
    }

    /**
     * Record a response activity. Optionally starts work (Assigned → In Progress).
     *
     * @param  array<int, UploadedFile>  $photos
     */
    public function respond(
        EnvironmentalConcern $concern,
        User $actor,
        string $notes,
        ResponseVisibility $visibility = ResponseVisibility::Public,
        array $photos = [],
        bool $startWork = false,
        ?CarbonInterface $at = null,
    ): ConcernResponse {
        $at = $this->moment($at);

        return $this->withEvidence(function () use ($concern, $actor, $notes, $visibility, $photos, $startWork, $at) {
            $concern = $this->lock($concern);
            $from = $concern->status;

            if (! in_array($from, [ConcernStatus::Assigned, ConcernStatus::InProgress], true)) {
                throw ValidationException::withMessages(['notes' => 'Responses can be recorded once a report is assigned and before it is resolved.']);
            }

            $response = ConcernResponse::query()->create([
                'environmental_concern_id' => $concern->id,
                'responder_id' => $actor->id,
                'notes' => $notes,
                'visibility' => $visibility,
                'responded_at' => $at,
            ]);

            $this->evidence->storeMany($concern, $photos, $actor, EvidencePurpose::Response, $response);
            $this->activity->log('concern.response_recorded', $concern, ['response_id' => $response->id, 'visibility' => $visibility->value], $actor);

            if ($startWork && $from === ConcernStatus::Assigned) {
                $concern->forceFill(['status' => ConcernStatus::InProgress, 'updated_at' => $at])->save();
                $this->recordHistory($concern, $from, ConcernStatus::InProgress, $actor, null, null, $at);
                ConcernStatusChanged::dispatch($concern, $from, ConcernStatus::InProgress, $actor, null, $at);
            } elseif ($visibility === ResponseVisibility::Public && $concern->reporter_id !== $actor->id) {
                $concern->reporter->notify(new ConcernResponsePosted($concern));
            }

            return $response;
        });
    }

    /**
     * Document the resolution and mark the report Resolved.
     *
     * @param  array<int, UploadedFile>  $photos
     */
    public function resolve(
        EnvironmentalConcern $concern,
        User $actor,
        string $description,
        array $photos = [],
        ?CarbonInterface $at = null,
    ): Resolution {
        $at = $this->moment($at);

        return $this->withEvidence(function () use ($concern, $actor, $description, $photos, $at) {
            $concern = $this->lock($concern);
            $from = $concern->status;

            $this->ensureTransition($from, ConcernStatus::Resolved);
            $this->ensureIndependentReviewer($concern, $actor);

            if ($photos === [] && config('ecomap.resolution_requires_evidence', true)) {
                throw ValidationException::withMessages(['photos' => 'Attach at least one photo showing the completed work.']);
            }

            $resolution = Resolution::query()->create([
                'environmental_concern_id' => $concern->id,
                'resolved_by_id' => $actor->id,
                'description' => $description,
                'resolved_at' => $at,
            ]);

            $this->evidence->storeMany($concern, $photos, $actor, EvidencePurpose::Resolution, resolution: $resolution);

            $concern->forceFill(['status' => ConcernStatus::Resolved, 'resolved_at' => $at, 'updated_at' => $at])->save();

            $this->recordHistory($concern, $from, ConcernStatus::Resolved, $actor, null, null, $at);
            $this->activity->log('concern.resolved', $concern, ['resolution_id' => $resolution->id], $actor);

            ConcernStatusChanged::dispatch($concern, $from, ConcernStatus::Resolved, $actor, null, $at);

            return $resolution;
        });
    }

    /**
     * Reopen a closed report. History and previous resolutions are kept.
     */
    public function reopen(EnvironmentalConcern $concern, User $actor, string $reason, ?CarbonInterface $at = null): EnvironmentalConcern
    {
        $at = $this->moment($at);

        return DB::transaction(function () use ($concern, $actor, $reason, $at) {
            $concern = $this->lock($concern);
            $from = $concern->status;
            $to = $from->reopensTo();

            if ($to === null) {
                throw ValidationException::withMessages(['status' => 'Only resolved, rejected, or duplicate reports can be reopened.']);
            }

            $this->ensureIndependentReviewer($concern, $actor);

            $attributes = ['status' => $to, 'updated_at' => $at];

            if ($from === ConcernStatus::Resolved) {
                Resolution::query()
                    ->where('environmental_concern_id', $concern->id)
                    ->whereNull('superseded_at')
                    ->update(['superseded_at' => $at]);
                $attributes['resolved_at'] = null;
            } else {
                $attributes['duplicate_of_id'] = null;
            }

            // Reopening answers a reporter's follow-up; the reason is the reply.
            ConcernFollowUp::query()
                ->where('environmental_concern_id', $concern->id)
                ->whereNull('closed_at')
                ->update([
                    'closed_at' => $at,
                    'closed_by_id' => $actor->id,
                    'outcome' => FollowUpOutcome::Reopened->value,
                    'reply' => $reason,
                    'updated_at' => $at,
                ]);

            $concern->forceFill($attributes)->save();

            $this->recordHistory($concern, $from, $to, $actor, $reason, null, $at);
            $this->activity->log('concern.reopened', $concern, ['from' => $from->value, 'to' => $to->value], $actor);

            ConcernStatusChanged::dispatch($concern, $from, $to, $actor, $reason, $at);

            return $concern;
        });
    }

    /**
     * The reporter says a resolved concern persists. Allowed once per
     * resolution, until {@see Resolution::followUpDeadline()}. MENRO is
     * notified and the report needs attention until they answer.
     */
    public function requestFollowUp(EnvironmentalConcern $concern, User $reporter, string $note): ConcernFollowUp
    {
        return DB::transaction(function () use ($concern, $reporter, $note) {
            $concern = $this->lock($concern);
            $resolution = $concern->activeResolution;

            if ($concern->reporter_id !== $reporter->id) {
                throw ValidationException::withMessages(['note' => 'Only the reporter can follow up on a report.']);
            }

            if ($concern->status !== ConcernStatus::Resolved || $resolution === null) {
                throw ValidationException::withMessages(['note' => 'Only resolved reports can be followed up.']);
            }

            if ($resolution->followUpDeadline()->isPast()) {
                throw ValidationException::withMessages(['note' => 'The follow-up period for this report has ended. If the concern has returned, submit a new report.']);
            }

            if (ConcernFollowUp::query()->where('resolution_id', $resolution->id)->exists()) {
                throw ValidationException::withMessages(['note' => 'You already told MENRO about this. They will reopen the report or reply to you.']);
            }

            $followUp = new ConcernFollowUp(['note' => $note]);
            $followUp->forceFill([
                'environmental_concern_id' => $concern->id,
                'resolution_id' => $resolution->id,
                'reporter_id' => $reporter->id,
            ])->save();

            $this->activity->log('concern.follow_up_requested', $concern, ['follow_up_id' => $followUp->id], $reporter);

            $recipients = $this->offices->administrators($concern->municipality_id);

            if ($concern->assignee?->isActive()) {
                $recipients->push($concern->assignee);
            }

            Notification::send(
                $recipients->unique('id')->reject(fn (User $user) => $user->id === $reporter->id),
                new ConcernFollowUpRequested($concern),
            );

            return $followUp;
        });
    }

    /**
     * Keep a report resolved after reviewing the reporter's follow-up; the
     * reply tells them why. Reopening the report closes it too.
     */
    public function closeFollowUp(EnvironmentalConcern $concern, User $actor, string $reply): ConcernFollowUp
    {
        return DB::transaction(function () use ($concern, $actor, $reply) {
            $concern = $this->lock($concern);
            $followUp = $concern->openFollowUp;

            if ($concern->status !== ConcernStatus::Resolved || $followUp === null) {
                throw ValidationException::withMessages(['reply' => 'This report has no follow-up waiting for a reply.']);
            }

            $followUp->forceFill([
                'closed_at' => now(),
                'closed_by_id' => $actor->id,
                'outcome' => FollowUpOutcome::KeptResolved,
                'reply' => $reply,
            ])->save();

            $this->activity->log('concern.follow_up_answered', $concern, ['follow_up_id' => $followUp->id, 'outcome' => FollowUpOutcome::KeptResolved->value], $actor);
            $concern->reporter->notify(new ConcernFollowUpAnswered($concern, $reply));

            return $followUp;
        });
    }

    public function setPriority(EnvironmentalConcern $concern, ConcernPriority $priority, User $actor): EnvironmentalConcern
    {
        if ($concern->priority === $priority) {
            return $concern;
        }

        $previous = $concern->priority;
        $concern->forceFill(['priority' => $priority])->save();
        $this->activity->log('concern.priority_changed', $concern, ['from' => $previous->value, 'to' => $priority->value], $actor);

        return $concern;
    }

    private function ensureTransition(ConcernStatus $from, ConcernStatus $to): void
    {
        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => sprintf('A report that is %s cannot move to %s.', $from->label(), $to->label()),
            ]);
        }
    }

    /**
     * Verification, rejection, duplicates, resolution, and reopening decide
     * EcoPoints and challenge progress, so nobody takes them on a report
     * they submitted themselves.
     */
    private function ensureIndependentReviewer(EnvironmentalConcern $concern, User $actor): void
    {
        if ($concern->reporter_id === $actor->id) {
            throw ValidationException::withMessages([
                'status' => 'Another MENRO administrator must review a report you submitted.',
            ]);
        }
    }

    private function validDuplicateTarget(EnvironmentalConcern $concern, ?EnvironmentalConcern $original): EnvironmentalConcern
    {
        if ($original === null
            || $original->id === $concern->id
            || $original->municipality_id !== $concern->municipality_id
            || in_array($original->status, [ConcernStatus::Rejected, ConcernStatus::Duplicate], true)) {
            throw ValidationException::withMessages([
                'duplicate_of_id' => 'Link the duplicate to an open or resolved report from the same municipality.',
            ]);
        }

        return $original;
    }

    private function lock(EnvironmentalConcern $concern): EnvironmentalConcern
    {
        return EnvironmentalConcern::query()->lockForUpdate()->findOrFail($concern->id);
    }

    private function recordHistory(
        EnvironmentalConcern $concern,
        ?ConcernStatus $from,
        ConcernStatus $to,
        ?User $actor,
        ?string $note,
        ?string $internalNote,
        CarbonInterface $at,
    ): void {
        ConcernStatusHistory::query()->create([
            'environmental_concern_id' => $concern->id,
            'from_status' => $from,
            'to_status' => $to,
            'changed_by_id' => $actor?->id,
            'note' => $note,
            'internal_note' => $internalNote,
            'created_at' => $at,
        ]);
    }

    private function moment(?CarbonInterface $at): CarbonInterface
    {
        return $at ?? CarbonImmutable::now();
    }

    /**
     * Run a transaction that writes evidence files, removing the files if
     * the transaction fails.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private function withEvidence(Closure $callback): mixed
    {
        try {
            $result = DB::transaction($callback);
            $this->evidence->forgetWritten();

            return $result;
        } catch (Throwable $exception) {
            $this->evidence->discardWritten();

            throw $exception;
        }
    }
}
