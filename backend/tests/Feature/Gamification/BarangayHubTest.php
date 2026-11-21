<?php

use App\Enums\ChallengeType;
use App\Enums\ConcernStatus;
use App\Enums\ScoringMethod;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeProgressEvent;
use App\Models\ChallengeWinner;
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\EnvironmentalConcern;
use App\Models\GalleryPost;
use App\Models\User;
use App\Notifications\BarangayTrophyEarned;
use App\Services\Challenges\ChallengeLifecycleService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->first] = createTenant();
    $this->second = Barangay::factory()->create(['municipality_id' => $this->municipality->id, 'name' => 'Zeta']);
    $this->quiet = Barangay::factory()->create(['municipality_id' => $this->municipality->id, 'name' => 'Alpha']);
    $this->resident = User::factory()->community($this->municipality, $this->first)->create();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
});

it('ranks barangays by verified reports, approved clean-ups, and event check-ins together', function () {
    // First: one verified report and one approved clean-up (2). Second: three check-ins (3).
    EnvironmentalConcern::factory()->inBarangay($this->first)->withStatus(ConcernStatus::Verified)->create();
    GalleryPost::factory()->by($this->resident)->approved()->create(['barangay_id' => $this->first->id]);
    GalleryPost::factory()->by($this->resident)->create(['barangay_id' => $this->first->id]);
    $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();

    foreach (range(1, 3) as $index) {
        EcoEventRegistration::query()->create([
            'eco_event_id' => $event->id,
            'user_id' => User::factory()->community($this->municipality, $this->second)->create()->id,
            'barangay_id' => $this->second->id,
            'ticket_code' => 'TICKET0'.$index,
            'registered_at' => now(),
        ])->forceFill(['checked_in_at' => now()])->save();
    }

    $this->actingAs($this->resident)->getJson(route('api.barangays.index', ['period' => 'all']))
        ->assertOk()
        ->assertJsonPath('data.barangays.0.barangay_id', $this->second->id)
        ->assertJsonPath('data.barangays.0.score', 3)
        ->assertJsonPath('data.barangays.0.event_check_ins', 3)
        ->assertJsonPath('data.barangays.0.contributors', 3)
        ->assertJsonPath('data.barangays.1.barangay_id', $this->first->id)
        ->assertJsonPath('data.barangays.1.score', 2)
        ->assertJsonPath('data.barangays.1.clean_ups', 1)
        ->assertJsonPath('data.barangays.1.is_mine', true)
        // Barangays without activity still appear, after the ranked ones.
        ->assertJsonPath('data.barangays.2.barangay_id', $this->quiet->id)
        ->assertJsonPath('data.barangays.2.rank', 3)
        ->assertJsonPath('data.barangays.2.score', 0);

    $this->actingAs($this->resident)->getJson(route('api.leaderboard', ['type' => 'barangay', 'period' => 'all']))
        ->assertOk()
        ->assertJsonPath('data.entries.1.clean_ups', 1)
        ->assertJsonPath('meta.total', 2);
});

it('shows a barangay\'s standing, officials by public name, and recent clean-ups', function () {
    $official = User::factory()->barangayOfficial($this->first)->create(['name' => 'Rosa Mendoza']);
    $post = GalleryPost::factory()->by($this->resident)->approved()->create(['barangay_id' => $this->first->id]);
    GalleryPost::factory()->by($this->resident)->create(['barangay_id' => $this->first->id]);

    $response = $this->actingAs($official)->getJson(route('api.barangays.show', $this->first))
        ->assertOk()
        ->assertJsonPath('data.officials', ['Rosa M.'])
        ->assertJsonPath('data.standing.all.clean_ups', 1)
        ->assertJsonPath('data.standing.all.rank', 1)
        ->assertJsonPath('data.recent_posts.0.id', $post->id)
        ->assertJsonCount(1, 'data.recent_posts')
        ->assertJsonPath('data.represented', true);

    expect(json_encode($response->json('data')))->not->toContain($official->email);
});

it('returns 404 for an inactive barangay', function () {
    $this->quiet->forceFill(['is_active' => false])->save();

    $this->actingAs($this->resident)->getJson(route('api.barangays.show', $this->quiet))->assertNotFound();
});

it('records the barangay podium when a barangay challenge ends and tells the winners\' officials once', function () {
    Notification::fake();
    $official = User::factory()->barangayOfficial($this->first)->create();
    $runnerUp = User::factory()->barangayOfficial($this->second)->create();
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['type' => ChallengeType::BarangayEco, 'scoring_method' => ScoringMethod::RankedBarangay]);

    foreach ([[$this->first, 3], [$this->second, 1]] as [$barangay, $count]) {
        $contributor = User::factory()->community($this->municipality, $barangay)->create();
        $participation = $challenge->participations()->create(['user_id' => $contributor->id, 'barangay_id' => $barangay->id, 'enrolled_at' => now()]);

        foreach (range(1, $count) as $ignored) {
            ChallengeProgressEvent::query()->create([
                'challenge_id' => $challenge->id,
                'challenge_participation_id' => $participation->id,
                'environmental_concern_id' => EnvironmentalConcern::factory()->inBarangay($barangay)->create()->id,
                'user_id' => $contributor->id,
                'barangay_id' => $barangay->id,
                'occurred_at' => now(),
            ]);
        }
    }

    app(ChallengeLifecycleService::class)->apply($challenge, 'complete', $this->admin);

    expect(ChallengeWinner::query()->orderBy('rank')->pluck('rank', 'barangay_id')->all())->toBe([$this->first->id => 1, $this->second->id => 2]);
    Notification::assertSentToTimes($official, BarangayTrophyEarned::class, 1);
    Notification::assertSentTo($runnerUp, BarangayTrophyEarned::class, fn (BarangayTrophyEarned $notice) => $notice->rank === 2);

    $rows = collect($this->actingAs($this->resident)->getJson(route('api.barangays.index'))->assertOk()->json('data.barangays'))->keyBy('barangay_id');

    expect($rows[$this->first->id])->toMatchArray(['trophies' => 1, 'wins' => 1])
        ->and($rows[$this->second->id])->toMatchArray(['trophies' => 1, 'wins' => 0])
        ->and($rows[$this->quiet->id])->toMatchArray(['trophies' => 0, 'wins' => 0]);
});
