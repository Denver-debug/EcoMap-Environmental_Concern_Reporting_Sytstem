<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\SystemSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->systemAdmin()->create();
});

function uploadAsset(string $slot, UploadedFile $file)
{
    return test()->actingAs(test()->admin)->post(route('api.admin.settings.assets.store', $slot), ['file' => $file], ['Accept' => 'application/json']);
}

it('uploads a logo, serves it publicly, and lists its URL in public settings', function () {
    uploadAsset('primary_logo', UploadedFile::fake()->image('logo.png', 640, 200))->assertCreated();

    $url = $this->getJson(route('api.settings.public'))->json('data.branding.assets.primary_logo');
    expect($url)->toStartWith('/api/branding/primary_logo?v=');

    $asset = app(SystemSettings::class)->get('branding.assets.primary_logo');
    Storage::disk('local')->assertExists($asset['path']);
    expect($asset['path'])->toStartWith('branding/primary_logo-')
        ->and($asset['mime'])->toBe('image/png');

    $this->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'");

    expect(ActivityLog::query()->where('action', 'settings.asset_uploaded')->exists())->toBeTrue();
});

it('scales large logos down and replaces the previous file', function () {
    uploadAsset('sidebar_logo', UploadedFile::fake()->image('wide.png', 3000, 900))->assertCreated();
    $first = app(SystemSettings::class)->get('branding.assets.sidebar_logo');
    expect($first['width'])->toBe(1024);

    uploadAsset('sidebar_logo', UploadedFile::fake()->image('new.webp', 400, 120))->assertCreated();
    $second = app(SystemSettings::class)->get('branding.assets.sidebar_logo');

    Storage::disk('local')->assertMissing($first['path']);
    Storage::disk('local')->assertExists($second['path']);
    expect($second['mime'])->toBe('image/webp');
});

it('removes a logo and falls back to the default', function () {
    uploadAsset('login_logo', UploadedFile::fake()->image('logo.jpg', 300, 300))->assertCreated();
    $path = app(SystemSettings::class)->get('branding.assets.login_logo')['path'];

    $this->actingAs($this->admin)->deleteJson(route('api.admin.settings.assets.destroy', 'login_logo'))->assertOk();

    Storage::disk('local')->assertMissing($path);
    $this->getJson(route('api.settings.public'))->assertJsonPath('data.branding.assets.login_logo', null);
    $this->get(route('api.branding.show', 'login_logo'))->assertNotFound();
});

it('refuses unsafe, oversized, or malformed uploads', function (string $slot, Closure $file) {
    uploadAsset($slot, $file())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);
})->with([
    'svg, which can carry scripts' => ['primary_logo', fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>')],
    'script disguised as an image' => ['primary_logo', fn () => UploadedFile::fake()->createWithContent('logo.png', 'not really an image')],
    'larger than 2 MB' => ['primary_logo', fn () => UploadedFile::fake()->image('big.png', 800, 800)->size(3000)],
    'too small' => ['primary_logo', fn () => UploadedFile::fake()->image('tiny.png', 16, 16)],
    'non-square favicon' => ['favicon', fn () => UploadedFile::fake()->image('icon.png', 64, 32)],
    'jpeg favicon' => ['favicon', fn () => UploadedFile::fake()->image('icon.jpg', 64, 64)],
]);

it('only accepts the known image slots', function () {
    uploadAsset('env', UploadedFile::fake()->image('logo.png', 100, 100))->assertNotFound();
});

it('is refused to anyone but system administrators', function () {
    ['office' => $office] = createTenant();
    $menroAdmin = User::factory()->menroAdmin($office)->create();

    $this->actingAs($menroAdmin)
        ->post(route('api.admin.settings.assets.store', 'primary_logo'), ['file' => UploadedFile::fake()->image('logo.png', 100, 100)], ['Accept' => 'application/json'])
        ->assertForbidden();
    $this->actingAs($menroAdmin)->deleteJson(route('api.admin.settings.assets.destroy', 'primary_logo'))->assertForbidden();
});
