<?php

use App\Enums\ChallengeStatus;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeRevision;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
    $this->systemAdmin = User::factory()->systemAdmin()->create();
});

function challengePayload(array $overrides = []): array
{
    return [
        'title' => 'Clean Coast October',
        'description' => 'Report coastal pollution so MENRO can respond quickly.',
        'instructions' => 'Submit a verified report with a clear photo.',
        'type' => 'verified_reporting',
        'scope' => 'municipality',
        'municipality_id' => test()->municipality->id,
        'starts_at' => now()->addDay()->toIso8601String(),
        'ends_at' => now()->addDays(30)->toIso8601String(),
        'requires_enrollment' => false,
        'metric' => 'verified_reports',
        'target_value' => 3,
        'scoring_method' => 'goal_completion',
        'reward_points' => 50,
        ...$overrides,
    ];
}

describe('create', function () {
    it('lets a MENRO administrator create a draft for their municipality', function () {
        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.challenges.store'), challengePayload())
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'draft')
            ->assertJsonPath('data.municipality_id', $this->municipality->id)
            ->assertJsonPath('data.permissions.rules_editable', true);

        $challenge = Challenge::query()->sole();
        expect($challenge->created_by_id)->toBe($this->menroAdmin->id)
            ->and(ChallengeRevision::query()->where('challenge_id', $challenge->id)->where('change_type', 'created')->exists())->toBeTrue();
    });

    it('returns 403 when a MENRO administrator creates for another municipality', function () {
        $this->actingAs($this->menroAdmin)
            ->postJson(route('api.manage.challenges.store'), challengePayload(['municipality_id' => $this->foreignMunicipality->id]))
            ->assertForbidden();
    });

    it('returns 403 when a MENRO administrator creates a platform challenge', function () {
        $this->actingAs($this->menroAdmin)
            ->postJson(route('api.manage.challenges.store'), challengePayload(['scope' => 'platform', 'municipality_id' => null]))
            ->assertForbidden();
    });

    it('lets a system administrator create a platform challenge', function () {
        $this->actingAs($this->systemAdmin)
            ->postJson(route('api.manage.challenges.store'), challengePayload(['scope' => 'platform', 'municipality_id' => $this->municipality->id]))
            ->assertCreated()
            ->assertJsonPath('data.scope.value', 'platform')
            ->assertJsonPath('data.municipality_id', null);
    });

    it('returns 403 to community members', function () {
        $resident = User::factory()->community($this->municipality)->create();

        $this->actingAs($resident)->postJson(route('api.manage.challenges.store'), challengePayload())->assertForbidden();
        $this->actingAs($resident)->getJson(route('api.manage.challenges.index'))->assertForbidden();
    });

    it('requires barangays from the challenge municipality', function () {
        $foreignBarangay = Barangay::factory()->create(['municipality_id' => $this->foreignMunicipality->id]);

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.challenges.store'), challengePayload([
            'scope' => 'barangay',
            'barangay_ids' => [$foreignBarangay->id],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['barangay_ids.0' => 'Every barangay must belong to the selected municipality.']);

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.challenges.store'), challengePayload([
            'scope' => 'barangay',
            'barangay_ids' => [$this->barangay->id],
        ]))->assertCreated()->assertJsonPath('data.barangays.0.id', $this->barangay->id);
    });

    it('validates the schedule and numeric limits', function () {
        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.challenges.store'), challengePayload([
            'starts_at' => now()->addDays(5)->toIso8601String(),
            'ends_at' => now()->addDays(2)->toIso8601String(),
            'target_value' => 0,
            'reward_points' => 5000,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['ends_at', 'target_value', 'reward_points']);
    });

    it('rejects barangay rankings for platform challenges', function () {
        $this->actingAs($this->systemAdmin)->postJson(route('api.manage.challenges.store'), challengePayload([
            'scope' => 'platform',
            'scoring_method' => 'ranked_barangay',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['scoring_method' => 'Barangay rankings need a municipality or barangay scope.']);
    });
});

describe('list and view', function () {
    it('shows MENRO administrators their own and platform challenges only', function () {
        $own = Challenge::factory()->forMunicipality($this->municipality)->create();
        $platform = Challenge::factory()->platform()->create();
        Challenge::factory()->forMunicipality($this->foreignMunicipality)->create();

        $ids = collect($this->actingAs($this->menroAdmin)->getJson(route('api.manage.challenges.index'))->assertOk()->json('data'))->pluck('id');

        expect($ids->all())->toEqualCanonicalizing([$own->id, $platform->id]);
    });

    it('returns 403 for another municipality\'s challenge', function () {
        $foreign = Challenge::factory()->forMunicipality($this->foreignMunicipality)->create();

        $this->actingAs($this->menroAdmin)->getJson(route('api.manage.challenges.show', $foreign))->assertForbidden();
    });

    it('lets MENRO administrators read but not edit platform challenges', function () {
        $platform = Challenge::factory()->platform()->create();

        $this->actingAs($this->menroAdmin)->getJson(route('api.manage.challenges.show', $platform))
            ->assertOk()
            ->assertJsonPath('data.permissions.can_manage', false);
        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.challenges.update', $platform), challengePayload(['scope' => 'platform']))
            ->assertForbidden();
    });
});

describe('edit', function () {
    it('edits a draft freely and records a revision', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->create(['created_by_id' => $this->menroAdmin->id]);

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.challenges.update', $challenge), challengePayload(['target_value' => 5, 'reward_points' => 80]))
            ->assertOk()
            ->assertJsonPath('data.target_value', 5)
            ->assertJsonPath('data.rules_version', 1);

        // MySQL's JSON type normalizes key order, so compare without order.
        $revision = ChallengeRevision::query()->where('challenge_id', $challenge->id)->where('change_type', 'updated')->sole();
        expect($revision->changes['target_value'])->toEqual(['from' => 3, 'to' => 5])
            ->and($revision->changed_by_id)->toBe($this->menroAdmin->id);
    });

    it('versions rule changes once a challenge is scheduled', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Scheduled)->create();

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.challenges.update', $challenge), challengePayload([
            'starts_at' => $challenge->starts_at->toIso8601String(),
            'ends_at' => $challenge->ends_at->toIso8601String(),
            'target_value' => 4,
        ]))->assertOk()->assertJsonPath('data.rules_version', 2);
    });

    it('locks rules and rewards while a challenge is active', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.challenges.update', $challenge), challengePayload([
            'starts_at' => $challenge->starts_at->toIso8601String(),
            'ends_at' => $challenge->ends_at->toIso8601String(),
            'reward_points' => 500,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['status']);

        expect($challenge->fresh()->reward_points)->toBe(50);
    });

    it('allows text edits and extending the end of an active challenge', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.challenges.update', $challenge), challengePayload([
            'title' => 'Clean Coast · extended',
            'starts_at' => $challenge->starts_at->toIso8601String(),
            'ends_at' => $challenge->ends_at->addDays(7)->toIso8601String(),
            'target_value' => $challenge->target_value,
            'reward_points' => $challenge->reward_points,
        ]))->assertOk()->assertJsonPath('data.title', 'Clean Coast · extended');
    });

    it('refuses to shorten an active challenge', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.challenges.update', $challenge), challengePayload([
            'starts_at' => $challenge->starts_at->toIso8601String(),
            'ends_at' => $challenge->ends_at->subDays(3)->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['ends_at']);
    });

    it('keeps completed challenges read-only', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Completed)->create();

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.challenges.update', $challenge), challengePayload([
            'starts_at' => $challenge->starts_at->toIso8601String(),
            'ends_at' => $challenge->ends_at->toIso8601String(),
            'title' => 'Rewritten history',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['status']);
    });

    it('duplicates a challenge into a new draft', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Completed)->create(['title' => 'Coastal sweep']);

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.challenges.duplicate', $challenge))
            ->assertCreated()
            ->assertJsonPath('data.title', 'Copy of Coastal sweep')
            ->assertJsonPath('data.status.value', 'draft');
    });
});
