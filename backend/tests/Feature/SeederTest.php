<?php

use App\Enums\ChallengeStatus;
use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use App\Services\GeoLocator;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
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

    // Demonstration pins cluster around hotspots but stay where Gloria accepts reports.
    $geo = app(GeoLocator::class);
    EnvironmentalConcern::query()->where('municipality_id', $gloria->id)->each(
        fn (EnvironmentalConcern $concern) => expect($geo->withinCoverage($gloria, (float) $concern->latitude, (float) $concern->longitude))->toBeTrue(),
    );
});

it('can be re-run without duplicating records', function () {
    $this->seed(DatabaseSeeder::class);
    $counts = [EnvironmentalConcern::query()->count(), User::query()->count(), Barangay::query()->count(), Challenge::query()->count()];

    $this->seed(DatabaseSeeder::class);

    expect([EnvironmentalConcern::query()->count(), User::query()->count(), Barangay::query()->count(), Challenge::query()->count()])->toBe($counts);
});

it('signs in with every development account documented in the README', function () {
    $this->seed(DatabaseSeeder::class);

    $documented = [
        'ana.reyes@ecomap.test' => 'community',
        'maria.santos@ecomap.test' => 'menro',
        'joel.mendoza@ecomap.test' => 'menro',
        'liza.ramos@ecomap.test' => 'menro',
        'district@ecomap.test' => 'district',
        'admin@ecomap.test' => 'admin',
        'demo.admin@ecomap.test' => 'menro',
        'demo.resident@ecomap.test' => 'community',
        'brgy.maligaya@ecomap.test' => 'community',
    ];

    foreach ($documented as $email => $home) {
        $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), ['email' => $email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.email', $email)
            ->assertJsonPath('data.is_demo', true)
            ->assertJsonPath('data.home', $home);
    }
});

it('restores development accounts when re-run without duplicating records', function () {
    $this->seed(DatabaseSeeder::class);
    $ana = User::query()->where('email', 'ana.reyes@ecomap.test')->sole();
    $ana->forceFill(['password' => 'changed-password', 'status' => UserStatus::Suspended])->save();
    $ana->roleAssignments()->delete();
    $counts = [User::query()->count(), EnvironmentalConcern::query()->count()];

    $this->seed(DatabaseSeeder::class);

    $ana->refresh();
    expect(Hash::check('password', $ana->password))->toBeTrue()
        ->and($ana->isActive())->toBeTrue()
        ->and($ana->roleSlugs())->toBe([RoleSlug::Community])
        ->and([User::query()->count(), EnvironmentalConcern::query()->count()])->toBe($counts);
});

it('refuses to modify a non-demo account that uses a development email', function () {
    $owner = User::factory()->create(['email' => 'admin@ecomap.test', 'password' => 'their-own-password']);

    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(RuntimeException::class, 'admin@ecomap.test');

    $owner->refresh();
    expect($owner->is_demo)->toBeFalse()
        ->and(Hash::check('their-own-password', $owner->password))->toBeTrue()
        ->and($owner->hasRole(RoleSlug::SystemAdmin))->toBeFalse();
});

it('never seeds demonstration data in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    app(DemoSeeder::class)->setContainer(app())->__invoke();

    expect(User::query()->count())->toBe(0)
        ->and(Challenge::query()->where('status', ChallengeStatus::Active)->count())->toBe(0);
});
