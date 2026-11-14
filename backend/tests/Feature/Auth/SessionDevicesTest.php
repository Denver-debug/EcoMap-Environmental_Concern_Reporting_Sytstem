<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\SpaBrowser;

beforeEach(function () {
    config(['session.driver' => 'database']);
    $this->user = User::factory()->create(['email' => 'ana@example.com', 'remember_token' => 'old-token']);
    DB::table('sessions')->insert([
        'id' => 'phone-session-id',
        'user_id' => $this->user->id,
        'ip_address' => '10.0.0.7',
        'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile',
        'payload' => '',
        'last_activity' => now()->subHour()->timestamp,
    ]);
    $this->browser = new SpaBrowser;
    $this->browser->post(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password'])->assertOk();
});

it('lists signed-in devices without exposing session ids', function () {
    $response = $this->browser->get(route('api.profile.sessions.index'))->assertOk()->assertJsonPath('meta.manageable', true);
    $devices = collect($response->json('data'));

    expect($devices)->toHaveCount(2)
        ->and($devices->where('current', true))->toHaveCount(1)
        ->and($devices->firstWhere('current', false)['ip_address'])->toBe('10.0.0.7')
        ->and(json_encode($response->json()))->not->toContain('phone-session-id')
        ->and(json_encode($response->json()))->not->toContain((string) $this->browser->sessionId());
});

it('signs out one other device', function () {
    $phone = collect($this->browser->get(route('api.profile.sessions.index'))->json('data'))->firstWhere('current', false);

    $this->browser->delete(route('api.profile.sessions.destroy', $phone['id']))->assertNoContent();

    expect(DB::table('sessions')->where('id', 'phone-session-id')->exists())->toBeFalse()
        ->and($this->user->fresh()->remember_token)->not->toBe('old-token');
    $this->browser->get(route('api.auth.me'))->assertOk();
});

it('will not sign out this device through the list', function () {
    $current = collect($this->browser->get(route('api.profile.sessions.index'))->json('data'))->firstWhere('current', true);

    $this->browser->delete(route('api.profile.sessions.destroy', $current['id']))->assertNotFound();
    $this->browser->get(route('api.auth.me'))->assertOk();
});

it('signs out every other device', function () {
    $this->browser->delete(route('api.profile.sessions.destroy-others'))->assertNoContent();

    expect(DB::table('sessions')->where('user_id', $this->user->id)->pluck('id')->all())->not->toContain('phone-session-id');
    $this->browser->get(route('api.auth.me'))->assertOk();
});

it('needs a recent confirmation to sign devices out', function () {
    config(['auth.require_recent_confirmation' => true]);
    $this->travel(16)->minutes();

    $this->browser->delete(route('api.profile.sessions.destroy-others'))->assertStatus(423);
    expect(DB::table('sessions')->where('id', 'phone-session-id')->exists())->toBeTrue();
});

it('does not reach other accounts\' sessions', function () {
    $other = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'someone-else', 'user_id' => $other->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $id = substr(hash_hmac('sha256', 'someone-else', (string) config('app.key')), 0, 32);

    $this->browser->delete(route('api.profile.sessions.destroy', $id))->assertNotFound();
    expect(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue();
});
