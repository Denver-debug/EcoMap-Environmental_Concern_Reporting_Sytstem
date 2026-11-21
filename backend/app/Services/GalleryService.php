<?php

namespace App\Services;

use App\Enums\ChallengeEntrant;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostKind;
use App\Enums\GalleryPostStatus;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\GalleryPost;
use App\Models\User;
use App\Notifications\GalleryPostReviewed;
use App\Notifications\GalleryPostSubmitted;
use App\Services\Challenges\ChallengeProgressService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Gallery posts from upload to review. Resident and barangay posts appear
 * once a MENRO administrator approves them; approving a clean-up pays the
 * clean-up point rule and counts toward clean-up missions. MENRO's own
 * posts are published directly and earn nothing. Nobody reviews their own
 * post.
 */
class GalleryService
{
    /**
     * @var list<string>
     */
    public const REVIEW_ACTIONS = ['approve', 'reject', 'remove', 'feature', 'unfeature'];

    public function __construct(
        private readonly GalleryMediaStorage $storage,
        private readonly PointLedger $ledger,
        private readonly BadgeEvaluator $badges,
        private readonly ChallengeProgressService $progress,
        private readonly OfficeDirectory $offices,
        private readonly SystemSettings $settings,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array{kind: string, author_type: string, municipality_id: int, barangay_id: int|null, challenge_id: int|null, title: string, caption: string|null, location_name: string|null}  $attributes
     * @param  list<UploadedFile>  $media  photos, and at most one video
     */
    public function create(User $author, array $attributes, array $media, ?UploadedFile $before = null, ?UploadedFile $poster = null, bool $isDemo = false): GalleryPost
    {
        try {
            $post = DB::transaction(function () use ($author, $attributes, $media, $before, $poster, $isDemo) {
                $kind = GalleryPostKind::from($attributes['kind']);
                $as = GalleryAuthorType::from($attributes['author_type']);
                $challenge = null;

                if ($kind === GalleryPostKind::ContestEntry) {
                    // The lock serializes entries so the entry limit holds.
                    $challenge = Challenge::query()->lockForUpdate()->with('barangays:id')->findOrFail($attributes['challenge_id']);
                    $this->ensureCanEnter($challenge, $author, $as, $attributes['municipality_id'], $attributes['barangay_id'] ?? null);
                }

                $post = new GalleryPost([...$attributes, 'challenge_id' => $challenge?->id]);
                $post->forceFill([
                    'user_id' => $author->id,
                    'is_demo' => $isDemo,
                    ...($as === GalleryAuthorType::Menro ? ['status' => GalleryPostStatus::Approved, 'published_at' => now()] : []),
                ])->save();

                $position = 0;

                if ($before !== null && $kind === GalleryPostKind::CleanUp) {
                    $this->storage->storeImage($post, $before, 'before', $position++);
                }

                foreach ($media as $file) {
                    if (GalleryMediaStorage::isVideo($file)) {
                        $this->storage->storeVideo($post, $file, $poster, $position++);
                    } else {
                        $this->storage->storeImage($post, $file, $kind === GalleryPostKind::CleanUp ? 'after' : 'photo', $position++);
                    }
                }

                if ($challenge !== null) {
                    ChallengeParticipation::query()->firstOrCreate(
                        ['challenge_id' => $challenge->id, 'user_id' => $author->id],
                        ['barangay_id' => $post->barangay_id ?? $author->barangay_id, 'enrolled_at' => now()],
                    );
                }

                $this->activity->log('gallery.posted', $post, ['kind' => $kind->value, 'author_type' => $as->value], $author);

                return $post;
            });

            $this->storage->forgetWritten();
        } catch (Throwable $exception) {
            $this->storage->discardWritten();

            throw $exception;
        }

        if ($post->status === GalleryPostStatus::Pending && $this->settings->enabled('notifications.notify_admins_on_submission')) {
            Notification::send(
                $this->offices->administrators($post->municipality_id)->reject(fn (User $admin) => $admin->id === $author->id),
                new GalleryPostSubmitted($post),
            );
        }

        return $post;
    }

    /**
     * approve, reject (with a reason the author reads), remove a published
     * post (with a reason), feature, or unfeature.
     *
     * @return array{post: GalleryPost, points_awarded: int}
     */
    public function review(GalleryPost $post, string $action, User $actor, ?string $note = null): array
    {
        return DB::transaction(function () use ($post, $action, $actor, $note) {
            $post = GalleryPost::query()->lockForUpdate()->with('user')->findOrFail($post->id);
            $now = CarbonImmutable::now();
            $points = 0;

            if (in_array($action, ['approve', 'reject'], true)) {
                if ($post->status !== GalleryPostStatus::Pending) {
                    throw ValidationException::withMessages(['action' => 'This post has already been reviewed.']);
                }

                // Approval pays EcoPoints, so another person decides.
                if ($post->user_id === $actor->id) {
                    throw ValidationException::withMessages(['action' => 'Another MENRO administrator must review your own post.']);
                }
            }

            if (in_array($action, ['reject', 'remove'], true) && blank($note)) {
                throw ValidationException::withMessages(['note' => 'Tell the author why, so they can post again.']);
            }

            if (in_array($action, ['remove', 'feature', 'unfeature'], true) && $post->status !== GalleryPostStatus::Approved) {
                throw ValidationException::withMessages(['action' => 'Only posts in the gallery can be featured or removed.']);
            }

            match ($action) {
                'approve' => $post->forceFill([
                    'status' => GalleryPostStatus::Approved,
                    'reviewed_by_id' => $actor->id,
                    'reviewed_at' => $now,
                    'published_at' => $now,
                    'review_note' => null,
                ])->save(),
                'reject' => $post->forceFill([
                    'status' => GalleryPostStatus::Rejected,
                    'reviewed_by_id' => $actor->id,
                    'reviewed_at' => $now,
                    'review_note' => $note,
                ])->save(),
                'remove' => $post->forceFill([
                    'status' => GalleryPostStatus::Removed,
                    'featured_at' => null,
                    'review_note' => $note,
                ])->save(),
                'feature' => $post->forceFill(['featured_at' => $post->featured_at ?? $now])->save(),
                'unfeature' => $post->forceFill(['featured_at' => null])->save(),
                default => throw ValidationException::withMessages(['action' => 'Unknown review action.']),
            };

            if ($action === 'approve') {
                $points = $this->ledger->awardForCleanup($post, $now)->points ?? 0;
                $this->progress->recordCleanupApproved($post, $now);

                if ($post->isContestEntry()) {
                    $this->countEntries($post);
                }

                // The ledger re-checks badges when it pays; check anyway when it did not.
                if ($points === 0) {
                    $this->badges->evaluate($post->user, $now);
                }
            }

            $this->activity->log('gallery.'.$action, $post, array_filter(['note' => $note, 'points' => $points ?: null]), $actor);

            // Featuring an already featured post changes nothing, so it tells nobody.
            if (in_array($action, ['approve', 'reject', 'remove'], true) || ($action === 'feature' && $post->wasChanged('featured_at'))) {
                $outcome = ['approve' => 'approved', 'reject' => 'rejected', 'remove' => 'removed', 'feature' => 'featured'][$action];
                $post->user->notify(new GalleryPostReviewed($post, $outcome, $points));
            }

            return ['post' => $post, 'points_awarded' => $points];
        });
    }

    /**
     * Cheer a published post, or take the cheer back. Returns the new count.
     */
    public function cheer(GalleryPost $post, User $user, bool $cheer): int
    {
        if ($cheer) {
            DB::table('gallery_post_cheers')->insertOrIgnore(['gallery_post_id' => $post->id, 'user_id' => $user->id, 'created_at' => now()]);
        } else {
            DB::table('gallery_post_cheers')->where('gallery_post_id', $post->id)->where('user_id', $user->id)->delete();
        }

        return DB::table('gallery_post_cheers')->where('gallery_post_id', $post->id)->count();
    }

    /**
     * Delete a post and its files. EcoPoints already credited for it stay,
     * as with every ledger entry.
     */
    public function delete(GalleryPost $post, User $actor): void
    {
        $post->loadMissing('media');

        DB::transaction(function () use ($post, $actor) {
            $this->activity->log('gallery.deleted', $post, ['title' => $post->title], $actor);
            $post->delete();

            if ($post->isContestEntry()) {
                $this->countEntries($post);
            }
        });

        $this->storage->deleteFiles($post);
    }

    /**
     * Why this entrant cannot enter the contest now, or null when they can:
     * the contest is open, it is for their municipality (and barangay), they
     * enter as the contest expects, and they have entries left.
     */
    public function entryProblem(Challenge $challenge, User $author, GalleryAuthorType $as, ?int $municipalityId, ?int $barangayId): ?string
    {
        $challenge->loadMissing('barangays:id');

        return match (true) {
            ! $challenge->isContest() => 'Choose a photo contest to enter.',
            $challenge->status !== ChallengeStatus::Active || now()->gt($challenge->ends_at) => 'This contest is not accepting entries right now.',
            $challenge->scope !== ChallengeScope::Platform && $challenge->municipality_id !== $municipalityId => 'This contest is for another municipality.',
            $challenge->entrant_type === ChallengeEntrant::Barangay && $as !== GalleryAuthorType::Barangay => 'Barangays enter this contest. Ask your barangay official to submit the entry.',
            $challenge->entrant_type === ChallengeEntrant::Individual && $as !== GalleryAuthorType::Resident => 'Residents enter this contest in their own name.',
            $challenge->scope === ChallengeScope::Barangay && ! $challenge->barangays->contains('id', $barangayId) => 'This contest is for selected barangays. Choose one of them.',
            $this->entriesUsed($challenge, $author, $barangayId) >= $challenge->entryLimit() => $challenge->entryLimit() === 1
                ? 'You have already entered this contest.'
                : sprintf('You have already submitted %d entries, the most this contest allows.', $challenge->entryLimit()),
            default => null,
        };
    }

    /**
     * Entries that count toward the limit: everything not rejected or
     * removed, per person (or per barangay in barangay contests).
     */
    public function entriesUsed(Challenge $challenge, User $author, ?int $barangayId): int
    {
        return GalleryPost::query()
            ->where('challenge_id', $challenge->id)
            ->whereNotIn('status', [GalleryPostStatus::Rejected, GalleryPostStatus::Removed])
            ->when(
                $challenge->entrant_type === ChallengeEntrant::Barangay,
                fn ($query) => $query->where('barangay_id', $barangayId),
                fn ($query) => $query->where('user_id', $author->id),
            )
            ->count();
    }

    private function ensureCanEnter(Challenge $challenge, User $author, GalleryAuthorType $as, int $municipalityId, ?int $barangayId): void
    {
        $problem = $this->entryProblem($challenge, $author, $as, $municipalityId, $barangayId);

        if ($problem !== null) {
            throw ValidationException::withMessages(['challenge_id' => $problem]);
        }
    }

    /**
     * A contest participant's progress is their number of approved entries.
     */
    private function countEntries(GalleryPost $post): void
    {
        $approved = GalleryPost::query()
            ->where('challenge_id', $post->challenge_id)
            ->where('user_id', $post->user_id)
            ->where('status', GalleryPostStatus::Approved)
            ->count();

        ChallengeParticipation::query()
            ->where('challenge_id', $post->challenge_id)
            ->where('user_id', $post->user_id)
            ->update(['progress' => $approved, 'updated_at' => now()]);
    }
}
