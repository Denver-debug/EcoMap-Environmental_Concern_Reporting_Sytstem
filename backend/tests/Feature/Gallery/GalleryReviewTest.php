<?php

use App\Enums\BadgeCriteria;
use App\Enums\ChallengeMetric;
use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostStatus;
use App\Enums\PointEvent;
use App\Enums\PointTransactionType;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\EcoPointTransaction;
use App\Models\GalleryPost;
use App\Models\PointRule;
use App\Models\User;
use App\Notifications\GalleryPostReviewed;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['office' => $this->otherOffice] = createTenant();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->staff = User::factory()->menroStaff($this->office)->create();
    $this->post = GalleryPost::factory()->by($this->resident)->create();
});

function review(GalleryPost $post, string $action, ?string $note = null, ?User $as = null)
{
    return test()->actingAs($as ?? test()->admin)->postJson(route('api.manage.gallery.review', $post), array_filter(['action' => $action, 'note' => $note]));
}

it('approves a clean-up, pays the clean-up point rule, and tells the author', function () {
    Notification::fake();

    review($this->post, 'approve')
        ->assertOk()
        ->assertJsonPath('data.status.value', 'approved')
        ->assertJsonPath('meta.points_awarded', 10);

    expect($this->post->fresh())
        ->status->toBe(GalleryPostStatus::Approved)
        ->reviewed_by_id->toBe($this->admin->id)
        ->published_at->not->toBeNull()
        ->and(EcoPointTransaction::query()->where('gallery_post_id', $this->post->id)->value('type'))->toBe(PointTransactionType::CleanupApproved);

    Notification::assertSentTo($this->resident, GalleryPostReviewed::class, fn (GalleryPostReviewed $notice) => $notice->outcome === 'approved' && $notice->points === 10);
});

it('uses the municipality\'s clean-up point rule', function () {
    PointRule::query()->create(['municipality_id' => $this->municipality->id, 'event' => PointEvent::CleanupApproved, 'points' => 15, 'is_active' => true]);

    review($this->post, 'approve')->assertOk()->assertJsonPath('meta.points_awarded', 15);
});

it('pays for at most the daily number of clean-ups per person, but still approves the rest', function () {
    config(['ecomap.gallery.daily_rewarded_cleanups' => 1]);
    $second = GalleryPost::factory()->by($this->resident)->create();

    review($this->post, 'approve')->assertJsonPath('meta.points_awarded', 10);
    review($second, 'approve')->assertOk()->assertJsonPath('meta.points_awarded', 0);

    expect($second->fresh()->status)->toBe(GalleryPostStatus::Approved)
        ->and(EcoPointTransaction::query()->where('user_id', $this->resident->id)->sum('points'))->toBe(10);
});

it('never pays for MENRO posts', function () {
    $menro = GalleryPost::factory()->by($this->staff)->create(['municipality_id' => $this->municipality->id, 'author_type' => GalleryAuthorType::Menro]);

    review($menro, 'approve')->assertOk()->assertJsonPath('meta.points_awarded', 0);
});

it('awards clean-up badges from approved posts', function () {
    $badge = Badge::factory()->create(['criteria_type' => BadgeCriteria::CleanupsApproved, 'threshold' => 1]);

    review($this->post, 'approve')->assertOk();

    expect($this->resident->badges()->whereKey($badge->id)->exists())->toBeTrue();
});

it('counts an approved clean-up toward an active clean-up mission', function () {
    $mission = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::ApprovedCleanups, 'target_value' => 1, 'reward_points' => 40]);
    $this->post->forceFill(['created_at' => now()])->save();

    review($this->post, 'approve')->assertOk();

    $participation = ChallengeParticipation::query()->where('challenge_id', $mission->id)->where('user_id', $this->resident->id)->firstOrFail();
    expect($participation->progress)->toBe(1)
        ->and($participation->completed_at)->not->toBeNull()
        ->and(EcoPointTransaction::query()->where('user_id', $this->resident->id)->sum('points'))->toBe(50);
});

it('refuses to let anyone approve their own post', function () {
    $own = GalleryPost::factory()->create(['municipality_id' => $this->municipality->id, 'user_id' => $this->admin->id]);

    review($own, 'approve')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['action' => 'Another MENRO administrator must review your own post.']);
});

it('rejects with a reason the author reads, and only once', function () {
    Notification::fake();

    review($this->post, 'reject')->assertUnprocessable()->assertJsonValidationErrors(['note' => 'Tell the author why, so they can post again.']);
    review($this->post, 'reject', 'The photo does not show the cleaned area.')->assertOk()->assertJsonPath('data.review_note', 'The photo does not show the cleaned area.');
    review($this->post, 'approve')->assertUnprocessable()->assertJsonValidationErrors(['action' => 'This post has already been reviewed.']);

    expect(EcoPointTransaction::query()->count())->toBe(0);
    Notification::assertSentTo($this->resident, GalleryPostReviewed::class, fn (GalleryPostReviewed $notice) => $notice->outcome === 'rejected');
});

it('features and removes only posts that are in the gallery', function () {
    review($this->post, 'feature')->assertUnprocessable();
    review($this->post, 'approve');

    review($this->post, 'feature')->assertOk()->assertJsonPath('data.featured', true);
    review($this->post, 'remove', 'A face is visible; the person asked for it to be taken down.')->assertOk()->assertJsonPath('data.status.value', 'removed')->assertJsonPath('data.featured', false);

    // Points already credited stay, like every ledger entry.
    expect(EcoPointTransaction::query()->where('gallery_post_id', $this->post->id)->exists())->toBeTrue();
    $this->actingAs(User::factory()->community($this->municipality)->create())->getJson(route('api.gallery.show', $this->post))->assertNotFound();
});

it('lets staff see the review queue but not decide', function () {
    $this->actingAs($this->staff)->getJson(route('api.manage.gallery.index'))->assertOk()->assertJsonPath('data.0.id', $this->post->id);

    review($this->post, 'approve', as: $this->staff)->assertForbidden();
});

it('returns 404 for posts from another municipality', function () {
    review($this->post, 'approve', as: User::factory()->menroAdmin($this->otherOffice)->create())->assertNotFound();
});

it('refuses residents on the review queue', function () {
    $this->actingAs($this->resident)->getJson(route('api.manage.gallery.index'))->assertForbidden();
});

it('lists the oldest pending posts of the reviewer\'s municipalities first', function () {
    $newer = GalleryPost::factory()->by($this->resident)->create(['created_at' => now()->addMinute()]);
    GalleryPost::factory()->create();

    $this->actingAs($this->admin)->getJson(route('api.manage.gallery.index'))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$this->post->id, $newer->id]);
});
