<?php

use App\Enums\ChallengeStatus;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

it('seeds Gloria as the configured office with labelled demonstration data', function () {
    $this->seed(DatabaseSeeder::class);

    $gloria = Municipality::query()->where('slug', 'gloria')->sole();

    expect($gloria->is_active)->toBeTrue()
        ->and($gloria->office?->name)->toBe('MENRO Gloria')
        ->and($gloria->boundary_geojson)->toBeNull()
        ->and(Barangay::query()->where('municipality_id', $gloria->id)->count())->toBe(27)
        ->and(Municipality::query()->where('is_active', false)->count())->toBe(6)
        ->and(ConcernCategory::query()->count())->toBe(6)
        ->and(EnvironmentalConcern::query()->where('is_demo', false)->count())->toBe(0)
        ->and(EnvironmentalConcern::query()->where('municipality_id', $gloria->id)->count())->toBe(60)
        ->and(User::query()->where('email', 'ana.reyes@ecomap.test')->sole()->reportedConcerns()->count())->toBe(8);

    expect(Challenge::query()->pluck('status')->map->value->unique()->sort()->values()->all())
        ->toBe(['active', 'completed', 'draft', 'scheduled']);
});

it('can be re-run without duplicating records', function () {
    $this->seed(DatabaseSeeder::class);
    $counts = [EnvironmentalConcern::query()->count(), User::query()->count(), Barangay::query()->count(), Challenge::query()->count()];

    $this->seed(DatabaseSeeder::class);

    expect([EnvironmentalConcern::query()->count(), User::query()->count(), Barangay::query()->count(), Challenge::query()->count()])->toBe($counts);
});

it('never seeds demonstration data in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    app(DemoSeeder::class)->setContainer(app())->__invoke();

    expect(User::query()->count())->toBe(0)
        ->and(Challenge::query()->where('status', ChallengeStatus::Active)->count())->toBe(0);
});
