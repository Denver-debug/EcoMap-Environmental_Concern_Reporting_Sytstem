<?php

use App\Enums\BadgeCriteria;
use App\Enums\ChallengeEntrant;
use App\Enums\ChallengeMetric;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Enums\GalleryAuthorType;
use App\Enums\ScoringMethod;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeWinner;
use App\Models\ConcernCategory;
use App\Models\EcoPointTransaction;
use App\Models\GalleryPost;
use App\Models\User;
use App\Notifications\BarangayTrophyEarned;
use App\Notifications\ContestResult;
use App\Services\Challenges\ChallengeLifecycleService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->otherMunicipality] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
    $this->contest = Challenge::factory()->forMunicipality($this->municipality)->active()->create([
        'type' => ChallengeType::PhotoContest,
        'metric' => ChallengeMetric::ContestEntries,
        'scoring_method' => ScoringMethod::Judged,
        'target_value' => 1,
        'reward_points' => 100,
        'max_rewarded_participants' => 2,
        'entry_limit' => 1,
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function enterContest(User $entrant, Challenge $contest, array $overrides = [])
{
    return test()->actingAs($entrant)->post(route('api.gallery.store'), [
        'kind' => 'contest_entry',
        'challenge_id' => $contest->id,
        'title' => 'The cleanest corner of our street',
        'media' => [UploadedFile::fake()->image('entry.jpg', 800, 600)],
        ...$overrides,
    ], ['Accept' => 'application/json']);
}

function endContest(Challenge $contest): void
{
    $contest->forceFill(['status' => ChallengeStatus::Completed, 'completed_at' => now()])->save();
}

/**
 * @param  list<int>  $winners
 */
function announce(Challenge $contest, array $winners, ?User $as = null)
{
    return test()->actingAs($as ?? test()->admin)->postJson(route('api.manage.challenges.winners.store', $contest), ['winners' => $winners]);
}

describe('rules', function () {
    it('requires photo contests to count entries and be judged, and only them', function () {
        $base = [
            'title' => 'Cleanest Street', 'description' => 'Show us the cleanest street.', 'scope' => 'municipality',
            'municipality_id' => $this->municipality->id, 'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(10)->toIso8601String(),
            'requires_enrollment' => false, 'target_value' => 1, 'reward_points' => 50,
        ];

        $this->actingAs($this->admin)->postJson(route('api.manage.challenges.store'), [...$base, 'type' => 'photo_contest', 'metric' => 'verified_reports', 'scoring_method' => 'goal_completion'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['metric' => 'A photo contest counts its approved entries.', 'scoring_method' => 'MENRO picks the winners of a photo contest.']);

        $this->actingAs($this->admin)->postJson(route('api.manage.challenges.store'), [...$base, 'type' => 'time_bound_mission', 'metric' => 'contest_entries', 'scoring_method' => 'judged', 'entrant_type' => 'barangay'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['metric' => 'Contest entries count only in photo contests.', 'scoring_method' => 'Only photo contests are judged.', 'entrant_type' => 'Only photo contests can be entered by barangays.']);

        $this->actingAs($this->admin)->postJson(route('api.manage.challenges.store'), [...$base, 'type' => 'photo_contest', 'metric' => 'contest_entries', 'scoring_method' => 'judged', 'entrant_type' => 'barangay', 'entry_limit' => 2, 'max_rewarded_participants' => 3])
            ->assertCreated()
            ->assertJsonPath('data.is_contest', true)
            ->assertJsonPath('data.entrant_type.value', 'barangay')
            ->assertJsonPath('data.entry_limit', 2)
            ->assertJsonPath('data.winner_limit', 3);
    });

    it('keeps report categories off missions that do not count reports', function () {
        $this->actingAs($this->admin)->postJson(route('api.manage.challenges.store'), [
            'title' => 'Clean-up month', 'description' => 'Post your clean-ups.', 'type' => 'time_bound_mission', 'scope' => 'municipality',
            'municipality_id' => $this->municipality->id, 'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(10)->toIso8601String(),
            'requires_enrollment' => false, 'metric' => 'approved_cleanups', 'target_value' => 3, 'scoring_method' => 'goal_completion', 'reward_points' => 50,
            'category_ids' => [ConcernCategory::factory()->create()->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['category_ids' => 'Categories filter reports, so they apply only to report metrics.']);
    });
});

describe('entries', function () {
    it('accepts an entry while the contest is active and enrolls the entrant', function () {
        enterContest($this->resident, $this->contest)->assertCreated()->assertJsonPath('data.challenge.id', $this->contest->id);

        $this->actingAs($this->resident)->getJson(route('api.challenges.show', $this->contest))
            ->assertOk()
            ->assertJsonPath('data.my_participation.progress', 0)
            ->assertJsonPath('data.my_entries.0.status.value', 'pending')
            ->assertJsonPath('data.entry.open', false)
            ->assertJsonPath('data.entry.remaining', 0);
    });

    it('holds each resident to the entry limit, counting rejected entries back', function () {
        enterContest($this->resident, $this->contest)->assertCreated();
        enterContest($this->resident, $this->contest)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['challenge_id' => 'You have already entered this contest.']);

        GalleryPost::query()->where('user_id', $this->resident->id)->firstOrFail()->forceFill(['status' => 'rejected'])->save();
        enterContest($this->resident, $this->contest)->assertCreated();
    });

    it('refuses entries before the contest starts and after it ends', function () {
        $this->contest->forceFill(['status' => ChallengeStatus::Scheduled])->save();
        enterContest($this->resident, $this->contest)->assertUnprocessable()->assertJsonValidationErrors(['challenge_id' => 'This contest is not accepting entries right now.']);

        endContest($this->contest);
        enterContest($this->resident, $this->contest)->assertUnprocessable()->assertJsonValidationErrors(['challenge_id' => 'This contest is not accepting entries right now.']);
    });

    it('refuses residents of another municipality', function () {
        enterContest(User::factory()->community($this->otherMunicipality)->create(), $this->contest)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['challenge_id' => 'This contest is for another municipality.']);
    });

    it('takes photos only', function () {
        enterContest($this->resident, $this->contest, ['media' => [UploadedFile::fake()->createWithContent('clip.mp4', mp4WithLocation())]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.media.0', 'Photo contests take photos only.');
    });

    it('lets only barangay accounts enter a barangay contest, once per barangay', function () {
        $this->contest->forceFill(['entrant_type' => ChallengeEntrant::Barangay])->save();
        $captain = User::factory()->barangayOfficial($this->barangay)->create();
        $kagawad = User::factory()->barangayOfficial($this->barangay)->create();

        enterContest($this->resident, $this->contest)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['challenge_id' => 'Barangays enter this contest. Ask your barangay official to submit the entry.']);

        enterContest($captain, $this->contest, ['author_type' => 'barangay', 'barangay_id' => $this->barangay->id])->assertCreated();
        enterContest($kagawad, $this->contest, ['author_type' => 'barangay', 'barangay_id' => $this->barangay->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['challenge_id' => 'You have already entered this contest.']);
    });

    it('counts approved entries as the entrant\'s progress without paying clean-up points', function () {
        $entry = GalleryPost::query()->findOrFail(enterContest($this->resident, $this->contest)->json('data.id'));

        $this->actingAs($this->admin)->postJson(route('api.manage.gallery.review', $entry), ['action' => 'approve'])
            ->assertOk()
            ->assertJsonPath('meta.points_awarded', 0);

        expect($this->contest->participations()->where('user_id', $this->resident->id)->value('progress'))->toBe(1);
    });
});

describe('winners', function () {
    beforeEach(function () {
        $this->runnerUp = User::factory()->community($this->municipality)->create();
        $this->entrant = User::factory()->community($this->municipality)->create();
        $this->first = GalleryPost::factory()->by($this->resident)->entryFor($this->contest)->approved()->create();
        $this->second = GalleryPost::factory()->by($this->runnerUp)->entryFor($this->contest)->approved()->create();
        $this->third = GalleryPost::factory()->by($this->entrant)->entryFor($this->contest)->approved()->create();
    });

    it('waits until the contest has ended', function () {
        announce($this->contest, [$this->first->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['winners' => 'End the contest before announcing the winners.']);
    });

    it('rewards the winners in order, tells every entrant, and shows the winners', function () {
        Notification::fake();
        $lens = Badge::factory()->create(['criteria_type' => BadgeCriteria::ContestWins, 'threshold' => 1]);
        endContest($this->contest);

        announce($this->contest, [$this->first->id, $this->second->id])
            ->assertOk()
            ->assertJsonPath('data.winners.0.rank', 1)
            ->assertJsonPath('data.winners.0.name', $this->resident->publicName())
            ->assertJsonPath('data.winners.0.post.id', $this->first->id)
            ->assertJsonPath('data.winners.1.post.id', $this->second->id);

        expect($this->first->fresh()->contest_rank)->toBe(1)
            ->and($this->second->fresh()->contest_rank)->toBe(2)
            ->and(EcoPointTransaction::query()->where('challenge_id', $this->contest->id)->pluck('points', 'user_id')->all())
            ->toBe([$this->resident->id => 100, $this->runnerUp->id => 100])
            ->and($this->resident->badges()->whereKey($lens->id)->exists())->toBeTrue();

        Notification::assertSentTo($this->resident, ContestResult::class, fn (ContestResult $result) => $result->rank === 1 && $result->points === 100);
        Notification::assertSentTo($this->entrant, ContestResult::class, fn (ContestResult $result) => $result->rank === null);

        $this->actingAs($this->entrant)->getJson(route('api.gallery.index', ['view' => 'winners']))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$this->first->id, $this->second->id]);
    });

    it('announces once and keeps winning entries in the record', function () {
        endContest($this->contest);
        announce($this->contest, [$this->first->id])->assertOk();

        announce($this->contest, [$this->second->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['winners' => 'The winners of this contest have already been announced.']);
        $this->actingAs($this->resident)->deleteJson(route('api.gallery.destroy', $this->first))->assertForbidden();
    });

    it('names at most the configured number of winners, from this contest\'s approved entries', function () {
        endContest($this->contest);
        $pending = GalleryPost::factory()->by($this->entrant)->entryFor($this->contest)->create();
        $elsewhere = GalleryPost::factory()->by($this->entrant)->approved()->create();

        announce($this->contest, [$this->first->id, $this->second->id, $this->third->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['winners' => 'Choose between 1 and 2 winning entries.']);
        announce($this->contest, [$pending->id])->assertUnprocessable()->assertJsonValidationErrors(['winners' => 'Choose different approved entries of this contest.']);
        announce($this->contest, [$elsewhere->id])->assertUnprocessable()->assertJsonValidationErrors(['winners' => 'Choose different approved entries of this contest.']);

        expect(ChallengeWinner::query()->count())->toBe(0);
    });

    it('gives each person one place', function () {
        $this->contest->forceFill(['entry_limit' => 2])->save();
        endContest($this->contest);
        $again = GalleryPost::factory()->by($this->resident)->entryFor($this->contest)->approved()->create();

        announce($this->contest, [$this->first->id, $again->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['winners' => 'Each person can win only one place.']);
    });

    it('refuses MENRO administrators of other municipalities', function () {
        endContest($this->contest);
        ['office' => $otherOffice] = createTenant();

        announce($this->contest, [$this->first->id], User::factory()->menroAdmin($otherOffice)->create())->assertForbidden();
    });

    it('awards a barangay contest to the barangay and tells its officials', function () {
        Notification::fake();
        $this->contest->forceFill(['entrant_type' => ChallengeEntrant::Barangay])->save();
        $captain = User::factory()->barangayOfficial($this->barangay)->create();
        $kagawad = User::factory()->barangayOfficial($this->barangay)->create();
        $entry = GalleryPost::factory()->by($captain)->entryFor($this->contest)->approved()->create(['author_type' => GalleryAuthorType::Barangay]);
        endContest($this->contest);

        announce($this->contest, [$entry->id])
            ->assertOk()
            ->assertJsonPath('data.winners.0.name', 'Barangay '.$this->barangay->name);

        expect(ChallengeWinner::query()->value('barangay_id'))->toBe($this->barangay->id);
        Notification::assertSentTo($captain, ContestResult::class);
        Notification::assertSentTo($kagawad, BarangayTrophyEarned::class);

        $this->actingAs($this->resident)->getJson(route('api.barangays.show', $this->barangay))
            ->assertOk()
            ->assertJsonPath('data.trophies.0.rank', 1)
            ->assertJsonPath('data.trophies.0.challenge.id', $this->contest->id);
    });

    it('lists approved entries for judging, most cheered first', function () {
        $this->second->cheeredBy()->attach([$this->resident->id, $this->entrant->id]);

        $this->actingAs($this->admin)->getJson(route('api.manage.challenges.entries', $this->contest))
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->second->id)
            ->assertJsonPath('data.0.cheers_count', 2);
    });
});

it('does not rank participants of a judged contest when it ends', function () {
    GalleryPost::factory()->by($this->resident)->entryFor($this->contest)->approved()->create();
    $this->contest->participations()->create(['user_id' => $this->resident->id, 'enrolled_at' => now()])->forceFill(['progress' => 1])->save();

    app(ChallengeLifecycleService::class)->apply($this->contest, 'complete', $this->admin);

    expect($this->contest->participations()->value('final_rank'))->toBeNull();
});
