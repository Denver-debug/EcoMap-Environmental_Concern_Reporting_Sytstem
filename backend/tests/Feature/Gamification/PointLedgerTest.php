<?php

use App\Enums\BadgeCriteria;
use App\Enums\ConcernStatus;
use App\Enums\PointEvent;
use App\Models\Badge;
use App\Models\Barangay;
use App\Models\ConcernCategory;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\PointRule;
use App\Models\User;
use App\Notifications\BadgeEarned;
use App\Services\ConcernWorkflowService;
use App\Services\PointLedger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->staff = User::factory()->menroStaff($this->office)->create();
    $this->reporter = User::factory()->community($this->municipality)->create();
    $this->workflow = app(ConcernWorkflowService::class);
});

function submitConcern(?User $reporter = null): EnvironmentalConcern
{
    return app(ConcernWorkflowService::class)->submit($reporter ?? test()->reporter, [
        'municipality_id' => test()->municipality->id,
        'concern_category_id' => ConcernCategory::factory()->create()->id,
        'description' => 'Plastic waste washed up along the shoreline after high tide.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);
}

function verifyConcern(EnvironmentalConcern $concern): void
{
    test()->workflow->transition($concern, ConcernStatus::UnderVerification, test()->admin);
    test()->workflow->transition($concern, ConcernStatus::Verified, test()->admin);
}

it('credits 25 points once when a report is verified', function () {
    $concern = submitConcern();
    expect(app(PointLedger::class)->balance($this->reporter))->toBe(0);

    verifyConcern($concern);

    expect(app(PointLedger::class)->balance($this->reporter))->toBe(25)
        ->and(EcoPointTransaction::query()->sole()->idempotency_key)->toBe("concern:{$concern->id}:report_verified");
});

it('never credits the same report event twice', function () {
    $concern = submitConcern();
    verifyConcern($concern);

    $second = app(PointLedger::class)->awardForConcern($concern->fresh(), PointEvent::ReportVerified);

    expect($second)->toBeNull()
        ->and(EcoPointTransaction::query()->count())->toBe(1);
});

it('credits nothing for rejected or duplicate reports', function () {
    $rejected = submitConcern();
    $this->workflow->transition($rejected, ConcernStatus::Rejected, $this->admin, 'Not an environmental concern.');

    $original = submitConcern();
    $duplicate = submitConcern();
    $this->workflow->transition($duplicate, ConcernStatus::Duplicate, $this->admin, duplicateOf: $original);

    expect(EcoPointTransaction::query()->count())->toBe(0);
});

it('adds no duplicate credit on resolution or after reopening', function () {
    $concern = submitConcern();
    verifyConcern($concern);
    $this->workflow->assign($concern, $this->staff, $this->admin);
    $this->workflow->transition($concern, ConcernStatus::InProgress, $this->staff);
    $this->workflow->resolve($concern, $this->staff, 'Shoreline cleaned.', [UploadedFile::fake()->image('done.jpg')]);
    $this->workflow->reopen($concern, $this->admin, 'Waste returned.');
    $this->workflow->resolve($concern, $this->staff, 'Cleaned again.', [UploadedFile::fake()->image('again.jpg')]);

    expect(app(PointLedger::class)->balance($this->reporter))->toBe(25);
});

it('uses a municipality rule over the platform rule', function () {
    PointRule::query()->create(['event' => PointEvent::ReportVerified, 'points' => 25]);
    PointRule::query()->create(['municipality_id' => $this->municipality->id, 'event' => PointEvent::ReportVerified, 'points' => 40]);

    verifyConcern(submitConcern());

    expect(app(PointLedger::class)->balance($this->reporter))->toBe(40);
});

it('pays nothing when the applicable rule is inactive', function () {
    PointRule::query()->create(['municipality_id' => $this->municipality->id, 'event' => PointEvent::ReportVerified, 'points' => 40, 'is_active' => false]);

    verifyConcern(submitConcern());

    expect(EcoPointTransaction::query()->count())->toBe(0);
});

it('does not credit a suspended reporter', function () {
    $concern = submitConcern();
    $this->reporter->forceFill(['status' => 'suspended'])->save();

    verifyConcern($concern);

    expect(EcoPointTransaction::query()->count())->toBe(0);
});

it('awards a badge once its criteria are met', function () {
    Notification::fake();
    $badge = Badge::factory()->criteria(BadgeCriteria::VerifiedReports, 1)->create(['name' => 'First Verified Report']);

    verifyConcern(submitConcern());
    verifyConcern(submitConcern());

    expect($this->reporter->badges()->pluck('badges.id')->all())->toBe([$badge->id]);
    Notification::assertSentToTimes($this->reporter, BadgeEarned::class, 1);
});

it('records administrative adjustments as signed entries', function () {
    $ledger = app(PointLedger::class);
    verifyConcern(submitConcern());

    $ledger->adjust($this->reporter, -10, 'Correction for a misclassified report', $this->admin);

    expect($ledger->balance($this->reporter))->toBe(15)
        ->and(EcoPointTransaction::query()->where('type', 'adjustment')->sole()->created_by_id)->toBe($this->admin->id);
});

describe('endpoints', function () {
    it('returns the balance and badge progress', function () {
        Badge::factory()->criteria(BadgeCriteria::VerifiedReports, 5)->create(['name' => 'Consistent Contributor']);
        verifyConcern(submitConcern());

        $this->actingAs($this->reporter)->getJson(route('api.gamification.summary'))
            ->assertOk()
            ->assertJsonPath('data.balance', 25)
            ->assertJsonPath('data.verified_reports', 1)
            ->assertJsonPath('data.badges.0.progress', 1)
            ->assertJsonPath('data.badges.0.earned_at', null)
            ->assertJsonPath('data.recent_transactions.0.points', 25);
    });

    it('ranks residents of one municipality by public name only', function () {
        verifyConcern(submitConcern());
        ['municipality' => $other] = createTenant();
        EcoPointTransaction::query()->create([
            'user_id' => User::factory()->create()->id,
            'municipality_id' => $other->id,
            'points' => 500,
            'type' => 'adjustment',
            'reason' => 'Other municipality',
            'idempotency_key' => 'test:other',
        ]);

        $response = $this->actingAs($this->reporter)->getJson(route('api.leaderboard', ['period' => 'all']))
            ->assertOk()
            ->assertJsonCount(1, 'data.entries')
            ->assertJsonPath('data.entries.0.points', 25)
            ->assertJsonPath('data.entries.0.is_me', true)
            ->assertJsonPath('data.me.rank', 1);

        expect($response->json('data.entries.0'))->not->toHaveKey('email')
            ->and($response->json('data.entries.0.name'))->toBe($this->reporter->publicName());
    });

    it('ranks barangays by verified reports', function () {
        $barangay = $this->municipality->barangays()->firstOrFail();
        EnvironmentalConcern::factory()->inBarangay($barangay)->withStatus(ConcernStatus::Verified)->count(2)->create();
        EnvironmentalConcern::factory()->inBarangay($barangay)->create();

        $this->actingAs($this->reporter)->getJson(route('api.leaderboard', ['type' => 'barangay', 'period' => 'all']))
            ->assertOk()
            ->assertJsonPath('data.entries.0.barangay_id', $barangay->id)
            ->assertJsonPath('data.entries.0.verified_reports', 2);
    });

    it('pages through the whole ranking and keeps the viewer\'s own rank', function () {
        foreach (range(1, 12) as $place) {
            EcoPointTransaction::query()->create([
                'user_id' => User::factory()->community($this->municipality)->create()->id,
                'municipality_id' => $this->municipality->id,
                'points' => 100 - $place,
                'type' => 'adjustment',
                'reason' => 'Leaderboard paging',
                'idempotency_key' => "test:place-{$place}",
            ]);
        }
        verifyConcern(submitConcern());

        $this->actingAs($this->reporter)->getJson(route('api.leaderboard', ['period' => 'all', 'page' => 2, 'per_page' => 5]))
            ->assertOk()
            ->assertJsonCount(5, 'data.entries')
            ->assertJsonPath('data.entries.0.rank', 6)
            ->assertJsonPath('data.entries.0.points', 94)
            ->assertJsonPath('data.me.rank', 13)
            ->assertJsonPath('data.me.points', 25)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total', 13);
    });

    it('pages the barangay ranking', function () {
        $first = $this->municipality->barangays()->firstOrFail();
        $second = Barangay::factory()->create(['municipality_id' => $this->municipality->id]);
        EnvironmentalConcern::factory()->inBarangay($first)->withStatus(ConcernStatus::Verified)->count(2)->create();
        EnvironmentalConcern::factory()->inBarangay($second)->withStatus(ConcernStatus::Verified)->create();

        $this->actingAs($this->reporter)->getJson(route('api.leaderboard', ['type' => 'barangay', 'period' => 'all', 'page' => 2, 'per_page' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'data.entries')
            ->assertJsonPath('data.entries.0.rank', 2)
            ->assertJsonPath('data.entries.0.barangay_id', $second->id)
            ->assertJsonPath('meta.total', 2);
    });
});
