<?php

use App\Enums\GalleryPostStatus;
use App\Models\Barangay;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Models\User;
use App\Notifications\GalleryPostSubmitted;
use App\Services\SystemSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->otherMunicipality, 'office' => $this->otherOffice] = createTenant();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
    $this->neighbor = User::factory()->community($this->municipality)->create();
    $this->outsider = User::factory()->community($this->otherMunicipality)->create();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->staff = User::factory()->menroStaff($this->office)->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function cleanUpPost(array $overrides = []): array
{
    return [
        'kind' => 'clean_up',
        'title' => 'Cleared the creek behind the chapel',
        'caption' => 'Six sacks of plastic, sorted for recycling.',
        'location_name' => 'Creek behind the chapel',
        'media' => [UploadedFile::fake()->image('after.jpg', 800, 600)],
        ...$overrides,
    ];
}

describe('store', function () {
    it('returns 401 without a session', function () {
        $this->postJson(route('api.gallery.store'), cleanUpPost())->assertUnauthorized();
    });

    it('creates a pending post in the resident\'s municipality and barangay and tells MENRO administrators', function () {
        Notification::fake();

        $response = $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'before_photo' => UploadedFile::fake()->image('before.jpg', 800, 600),
        ]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'pending')
            ->assertJsonPath('data.author.type.value', 'resident')
            ->assertJsonPath('data.author.name', $this->resident->publicName())
            ->assertJsonPath('data.has_before_after', true)
            ->assertJsonPath('data.municipality.id', $this->municipality->id)
            ->assertJsonPath('data.barangay.id', $this->barangay->id);

        $post = GalleryPost::query()->findOrFail($response->json('data.id'));
        expect($post->media->pluck('role')->all())->toBe(['before', 'after']);
        Storage::disk('local')->assertExists($post->media->first()->path);
        Notification::assertSentTo($this->admin, GalleryPostSubmitted::class);
        Notification::assertNotSentTo($this->staff, GalleryPostSubmitted::class);
    });

    it('publishes MENRO posts directly for a municipality the staff member works in', function () {
        $this->actingAs($this->staff)->post(route('api.gallery.store'), cleanUpPost([
            'author_type' => 'menro',
            'municipality_id' => $this->municipality->id,
        ]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'approved')
            ->assertJsonPath('data.author.name', $this->office->name);
    });

    it('forbids posting as MENRO for another municipality', function () {
        $this->actingAs($this->staff)->post(route('api.gallery.store'), cleanUpPost([
            'author_type' => 'menro',
            'municipality_id' => $this->otherMunicipality->id,
        ]), ['Accept' => 'application/json'])->assertForbidden();
    });

    it('lets a barangay official post for the barangay they represent, and nobody else', function () {
        $official = User::factory()->barangayOfficial($this->barangay)->create();
        $otherBarangay = Barangay::factory()->create(['municipality_id' => $this->municipality->id]);

        $this->actingAs($official)->post(route('api.gallery.store'), cleanUpPost(['author_type' => 'barangay', 'barangay_id' => $this->barangay->id]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.author.name', 'Barangay '.$this->barangay->name)
            ->assertJsonPath('data.author.posted_by', $official->publicName());

        $this->actingAs($official)->post(route('api.gallery.store'), cleanUpPost(['author_type' => 'barangay', 'barangay_id' => $otherBarangay->id]), ['Accept' => 'application/json'])
            ->assertForbidden();
        $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost(['author_type' => 'barangay', 'barangay_id' => $this->barangay->id]), ['Accept' => 'application/json'])
            ->assertForbidden();
    });

    it('refuses residents who have not verified their email', function () {
        $unverified = User::factory()->unverified()->community($this->municipality)->create();

        $this->actingAs($unverified)->post(route('api.gallery.store'), cleanUpPost(), ['Accept' => 'application/json'])->assertForbidden();
        expect(GalleryPost::query()->count())->toBe(0);
    });

    it('requires a kind, a title, and at least one photo or video', function () {
        $this->actingAs($this->resident)->postJson(route('api.gallery.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['kind', 'title', 'media'])
            ->assertJsonPath('errors.media.0', 'Add at least one photo or video.');
    });

    it('rejects files that are neither photos nor MP4 or MOV videos', function () {
        $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'media' => [UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')],
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['media.0' => ['Photos must be JPG, PNG, or WebP; videos must be MP4 or MOV.']]);
    });

    it('accepts one video at most', function () {
        $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'media' => [
                UploadedFile::fake()->createWithContent('one.mp4', mp4WithLocation()),
                UploadedFile::fake()->createWithContent('two.mp4', mp4WithLocation()),
            ],
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.media.0', 'Add one video at most.');
    });

    it('limits video size separately from photos', function () {
        config(['ecomap.gallery.max_video_kilobytes' => 1]);

        $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'media' => [UploadedFile::fake()->createWithContent('clip.mp4', mp4WithLocation().str_repeat("\0", 2048))],
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['media.0' => ['Each video must be 1 KB or smaller.']]);
    });

    it('rejects a before photo on a contest entry', function () {
        $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'kind' => 'contest_entry',
            'before_photo' => UploadedFile::fake()->image('before.jpg'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['before_photo' => 'Before photos are for clean-up posts.', 'challenge_id' => 'Choose the photo contest to enter.']);
    });
});

describe('media privacy', function () {
    it('re-encodes photos so no location metadata survives', function () {
        // A JPEG with an EXIF APP1 segment carrying a GPS marker after the SOI marker.
        $jpeg = UploadedFile::fake()->image('gps.jpg', 400, 300)->getContent();
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', 30).'Exif'."\0\0".'GPSLatitude=12.97N'.substr($jpeg, 2);

        $response = $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'media' => [UploadedFile::fake()->createWithContent('gps.jpg', $withExif)],
        ]), ['Accept' => 'application/json'])->assertCreated();

        $media = GalleryMedia::query()->where('gallery_post_id', $response->json('data.id'))->firstOrFail();
        expect(Storage::disk('local')->get($media->path))->not->toContain('GPSLatitude');
    });

    it('stores videos with their recording location removed', function () {
        $response = $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'media' => [UploadedFile::fake()->createWithContent('clip.mp4', mp4WithLocation('+12.9876+121.4567/'))],
            'video_poster' => UploadedFile::fake()->image('still.jpg', 320, 180),
        ]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.has_video', true);

        $media = GalleryMedia::query()->where('gallery_post_id', $response->json('data.id'))->firstOrFail();
        expect($media->type)->toBe('video')
            ->and($media->mime_type)->toBe('video/mp4')
            ->and(Storage::disk('local')->get($media->path))->not->toContain('+12.9876+121.4567/')
            ->and($media->poster_path)->not->toBeNull();
    });

    it('refuses a file that only claims to be a video', function () {
        $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'media' => [UploadedFile::fake()->create('clip.mp4', 4, 'video/mp4')],
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.media.0', 'The video could not be read. Use an MP4 or MOV video from your phone or camera.');

        expect(GalleryPost::query()->count())->toBe(0)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('streams videos in byte ranges for the people who may see the post', function () {
        $post = GalleryPost::query()->findOrFail($this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost([
            'media' => [UploadedFile::fake()->createWithContent('clip.mp4', mp4WithLocation())],
        ]), ['Accept' => 'application/json'])->json('data.id'));
        $media = $post->media->firstOrFail();

        $this->actingAs($this->resident)->get(route('api.gallery.media.show', $media), ['Range' => 'bytes=0-9'])
            ->assertStatus(206)
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Content-Range', 'bytes 0-9/'.$media->size_bytes);

        // Pending: hidden from neighbours and from other municipalities.
        $this->actingAs($this->neighbor)->get(route('api.gallery.media.show', $media))->assertNotFound();
        $this->actingAs($this->staff)->get(route('api.gallery.media.show', $media), ['Range' => 'bytes=0-9'])->assertStatus(206);
    });
});

describe('visibility', function () {
    it('shows pending posts only to their author and the municipality\'s MENRO personnel', function () {
        $pending = GalleryPost::factory()->by($this->resident)->create();

        $this->actingAs($this->resident)->getJson(route('api.gallery.show', $pending))->assertOk();
        $this->actingAs($this->staff)->getJson(route('api.gallery.show', $pending))->assertOk();
        $this->actingAs($this->neighbor)->getJson(route('api.gallery.show', $pending))->assertNotFound();
        $this->actingAs(User::factory()->menroAdmin($this->otherOffice)->create())->getJson(route('api.gallery.show', $pending))->assertNotFound();
    });

    it('lists approved posts of the user\'s municipality, newest first, and the author\'s own posts in every state', function () {
        $older = GalleryPost::factory()->by($this->neighbor)->approved()->create(['published_at' => now()->subDay()]);
        $newer = GalleryPost::factory()->by($this->neighbor)->approved()->create();
        GalleryPost::factory()->by($this->outsider)->approved()->create();
        $mine = GalleryPost::factory()->by($this->resident)->create();

        $this->actingAs($this->resident)->getJson(route('api.gallery.index'))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$newer->id, $older->id]);

        $this->actingAs($this->resident)->getJson(route('api.gallery.index', ['view' => 'mine']))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$mine->id])
            ->assertJsonPath('data.0.status.value', 'pending');
    });

    it('shows public names only, the author\'s eco level, and the viewer\'s own cheer', function () {
        $post = GalleryPost::factory()->by($this->neighbor)->approved()->create();
        $post->cheeredBy()->attach($this->resident);

        $response = $this->actingAs($this->resident)->getJson(route('api.gallery.show', $post))
            ->assertOk()
            ->assertJsonPath('data.author.name', $this->neighbor->publicName())
            ->assertJsonPath('data.author.level.name', 'Seedling')
            ->assertJsonPath('data.cheers_count', 1)
            ->assertJsonPath('data.cheered', true);

        expect($response->json('data.author'))->not->toHaveKey('email');
    });
});

describe('cheers', function () {
    it('counts one cheer per person and lets them take it back', function () {
        $post = GalleryPost::factory()->by($this->neighbor)->approved()->create();

        $this->actingAs($this->resident)->postJson(route('api.gallery.cheer', $post))->assertOk()->assertJsonPath('data.cheers_count', 1);
        $this->actingAs($this->resident)->postJson(route('api.gallery.cheer', $post))->assertOk()->assertJsonPath('data.cheers_count', 1);
        $this->actingAs($this->resident)->deleteJson(route('api.gallery.uncheer', $post))->assertOk()->assertJsonPath('data.cheers_count', 0);
    });

    it('forbids cheering your own post and returns 404 for unpublished posts', function () {
        $own = GalleryPost::factory()->by($this->resident)->approved()->create();
        $pending = GalleryPost::factory()->by($this->neighbor)->create();

        $this->actingAs($this->resident)->postJson(route('api.gallery.cheer', $own))->assertForbidden();
        $this->actingAs($this->resident)->postJson(route('api.gallery.cheer', $pending))->assertNotFound();
    });
});

describe('destroy', function () {
    it('lets the author delete their post and its files', function () {
        $id = $this->actingAs($this->resident)->post(route('api.gallery.store'), cleanUpPost(), ['Accept' => 'application/json'])->json('data.id');
        $path = GalleryMedia::query()->where('gallery_post_id', $id)->value('path');

        $this->actingAs($this->resident)->deleteJson(route('api.gallery.destroy', $id))->assertNoContent();

        expect(GalleryPost::query()->find($id))->toBeNull();
        Storage::disk('local')->assertMissing($path);
    });

    it('forbids deleting someone else\'s post and keeps winning contest entries', function () {
        $published = GalleryPost::factory()->by($this->neighbor)->approved()->create();
        $winner = GalleryPost::factory()->by($this->resident)->approved()->create(['contest_rank' => 1]);
        $winner->forceFill(['contest_rank' => 1])->save();

        $this->actingAs($this->resident)->deleteJson(route('api.gallery.destroy', $published))->assertForbidden();
        $this->actingAs($this->resident)->deleteJson(route('api.gallery.destroy', $winner))->assertForbidden();
        expect($winner->fresh()?->status)->toBe(GalleryPostStatus::Approved);
    });
});

it('returns 404 when an administrator turns the gallery off', function () {
    app(SystemSettings::class)->update(['features.gallery' => false], User::factory()->systemAdmin()->create());

    $this->actingAs($this->resident)->getJson(route('api.gallery.index'))->assertNotFound();
    $this->actingAs($this->staff)->getJson(route('api.gallery.index'))->assertOk();
});
