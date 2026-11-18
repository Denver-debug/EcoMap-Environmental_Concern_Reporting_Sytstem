<?php

use App\Models\EnvironmentalConcern;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\ConcernStatusUpdated;
use App\Services\PushNotifications;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Psr\Http\Message\RequestInterface;

const FCM_ENDPOINT = 'https://fcm.googleapis.com/fcm/send/device-token';

function pushOn(): void
{
    $keys = VAPID::createVapidKeys();
    config(['services.webpush.public_key' => $keys['publicKey'], 'services.webpush.private_key' => $keys['privateKey']]);
}

/**
 * Browser-side subscription keys: a P-256 public key and a 16-byte secret.
 *
 * @return array{p256dh: string, auth: string}
 */
function browserKeys(): array
{
    return [
        'p256dh' => VAPID::createVapidKeys()['publicKey'],
        'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
    ];
}

function subscribe(User $user, string $endpoint = FCM_ENDPOINT): PushSubscription
{
    $keys = browserKeys();

    return $user->pushSubscriptions()->forceCreate([
        'endpoint' => $endpoint,
        'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
        'public_key' => $keys['p256dh'],
        'auth_token' => $keys['auth'],
    ]);
}

/**
 * Answer every push with $responses in turn and record what was sent.
 *
 * @param  list<Response>  $responses
 * @return ArrayObject<int, array{request: RequestInterface}>
 */
function fakePushService(array $responses): ArrayObject
{
    $history = new ArrayObject;
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    app()->instance(PushNotifications::class, new class(new Client(['handler' => $stack])) extends PushNotifications
    {
        public function __construct(private readonly Client $http) {}

        protected function client(): WebPush
        {
            $webPush = parent::client();
            $http = $this->http;
            (fn () => $this->client = $http)->call($webPush);

            return $webPush;
        }
    });

    return $history;
}

beforeEach(function () {
    $this->withoutDefer();
    $this->user = User::factory()->create();
    $this->concern = EnvironmentalConcern::factory()->reportedBy($this->user)->create();
});

it('reports push as off until VAPID keys are set', function () {
    $this->actingAs($this->user)->getJson(route('api.push-subscriptions.key'))
        ->assertOk()
        ->assertJsonPath('data.enabled', false)
        ->assertJsonPath('data.public_key', null);

    $this->actingAs($this->user)->postJson(route('api.push-subscriptions.store'), ['endpoint' => FCM_ENDPOINT, 'keys' => browserKeys()])
        ->assertNotFound();
});

it('returns the public key when push is on', function () {
    pushOn();

    $this->actingAs($this->user)->getJson(route('api.push-subscriptions.key'))
        ->assertOk()
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.public_key', config('services.webpush.public_key'));
});

it('registers a device and moves it to whoever signs in on it next', function () {
    pushOn();

    $this->actingAs($this->user)->postJson(route('api.push-subscriptions.store'), ['endpoint' => FCM_ENDPOINT, 'keys' => browserKeys()])
        ->assertCreated();

    $other = User::factory()->create();
    $this->actingAs($other)->postJson(route('api.push-subscriptions.store'), ['endpoint' => FCM_ENDPOINT, 'keys' => browserKeys()])
        ->assertOk();

    expect(PushSubscription::query()->count())->toBe(1)
        ->and(PushSubscription::query()->first()->user_id)->toBe($other->id);
});

it('only accepts endpoints on known push services', function (string $endpoint) {
    pushOn();

    $this->actingAs($this->user)->postJson(route('api.push-subscriptions.store'), ['endpoint' => $endpoint, 'keys' => browserKeys()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('endpoint');
})->with([
    'plain http' => 'http://fcm.googleapis.com/fcm/send/x',
    'internal host' => 'https://localhost/admin',
    'look-alike host' => 'https://fcm.googleapis.com.evil.example/x',
    'custom port' => 'https://fcm.googleapis.com:8443/x',
]);

it('accepts Apple, Mozilla, and Windows push services', function () {
    expect(PushNotifications::allowedEndpoint('https://web.push.apple.com/abc'))->toBeTrue()
        ->and(PushNotifications::allowedEndpoint('https://updates.push.services.mozilla.com/wpush/v2/abc'))->toBeTrue()
        ->and(PushNotifications::allowedEndpoint('https://wns2-par02p.notify.windows.com/w/?token=abc'))->toBeTrue();
});

it('unregisters only the signed-in user\'s device', function () {
    subscribe($this->user);

    $this->actingAs(User::factory()->create())->deleteJson(route('api.push-subscriptions.destroy'), ['endpoint' => FCM_ENDPOINT])->assertNoContent();
    expect(PushSubscription::query()->count())->toBe(1);

    $this->actingAs($this->user)->deleteJson(route('api.push-subscriptions.destroy'), ['endpoint' => FCM_ENDPOINT])->assertNoContent();
    expect(PushSubscription::query()->count())->toBe(0);
});

it('pushes in-app notifications to the user\'s devices', function () {
    pushOn();
    subscribe($this->user);
    $history = fakePushService([new Response(201)]);

    $this->user->notify(new ConcernStatusUpdated($this->concern));

    expect($history)->toHaveCount(1);
    $request = $history[0]['request'];
    expect((string) $request->getUri())->toBe(FCM_ENDPOINT)
        ->and($request->getHeaderLine('Content-Encoding'))->toBe('aes128gcm')
        ->and($request->getHeaderLine('Authorization'))->toStartWith('vapid ')
        ->and(PushSubscription::query()->first()->last_sent_at)->not->toBeNull();
});

it('deletes subscriptions the push service reports gone', function () {
    pushOn();
    subscribe($this->user);
    fakePushService([new Response(410)]);

    $this->user->notify(new ConcernStatusUpdated($this->concern));

    expect(PushSubscription::query()->count())->toBe(0);
});

it('keeps the notification when the push service fails', function () {
    pushOn();
    subscribe($this->user);
    fakePushService([new Response(500)]);

    $this->user->notify(new ConcernStatusUpdated($this->concern));

    expect($this->user->notifications()->count())->toBe(1)
        ->and(PushSubscription::query()->count())->toBe(1);
});

it('sends nothing while push is off', function () {
    subscribe($this->user);
    $history = fakePushService([]);

    $this->user->notify(new ConcernStatusUpdated($this->concern));

    expect($history)->toHaveCount(0)
        ->and($this->user->notifications()->count())->toBe(1);
});
