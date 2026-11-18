<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Support\Collection;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Sends in-app notifications to users' browsers and installed apps through
 * the Web Push protocol (VAPID). Messages collected during a request or
 * command go out together after the response, so a slow push service never
 * delays the action that caused them. There is no queue worker in
 * production; see docs/ARCHITECTURE.md.
 *
 * Off until both VAPID keys are set (php artisan ecomap:vapid-keys).
 */
class PushNotifications
{
    /**
     * Push services browsers use. Subscriptions are only accepted for these
     * hosts, so the server never posts to an address a user made up.
     */
    public const PUSH_HOSTS = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'updates.push.services.mozilla.com',
        'push.services.mozilla.com',
        'web.push.apple.com',
        'notify.windows.com',
    ];

    /** @var array<int, list<array<string, mixed>>> Messages per user id. */
    private array $outbox = [];

    public function enabled(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function publicKey(): ?string
    {
        return $this->enabled() ? config('services.webpush.public_key') : null;
    }

    /**
     * Whether an endpoint belongs to a known push service: https, on one of
     * PUSH_HOSTS or a subdomain of one.
     */
    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach (self::PUSH_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Queue a message for a user. The first call in a request schedules
     * delivery after the response.
     *
     * @param  array{title: string, body?: string|null, link?: string|null, kind?: string|null, id?: string|null}  $message
     */
    public function queue(User $user, array $message): void
    {
        if (! $this->enabled()) {
            return;
        }

        $first = $this->outbox === [];
        $this->outbox[$user->id][] = $message;

        if ($first) {
            defer(fn () => $this->flush());
        }
    }

    /**
     * Send everything queued. Subscriptions the push service reports gone
     * (404 or 410) are deleted. Failures are reported and never thrown.
     */
    public function flush(): void
    {
        $outbox = $this->outbox;
        $this->outbox = [];

        if ($outbox === []) {
            return;
        }

        try {
            $this->deliver($outbox);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $outbox
     */
    private function deliver(array $outbox): void
    {
        /** @var Collection<int, PushSubscription> $subscriptions */
        $subscriptions = PushSubscription::query()->whereIn('user_id', array_keys($outbox))->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        $webPush = $this->client();

        foreach ($subscriptions as $subscription) {
            foreach ($outbox[$subscription->user_id] as $message) {
                $webPush->queueNotification(
                    new Subscription($subscription->endpoint, $subscription->public_key, $subscription->auth_token, $subscription->content_encoding),
                    json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                );
            }
        }

        $expired = [];
        $delivered = [];

        /** @var MessageSentReport $report */
        foreach ($webPush->flush() as $report) {
            $hash = PushSubscription::hashEndpoint($report->getEndpoint());

            if ($report->isSuccess()) {
                $delivered[$hash] = true;
            } elseif ($report->isSubscriptionExpired()) {
                $expired[$hash] = true;
            }
        }

        if ($expired !== []) {
            PushSubscription::query()->whereIn('endpoint_hash', array_keys($expired))->delete();
        }

        if ($delivered !== []) {
            PushSubscription::query()->whereIn('endpoint_hash', array_keys($delivered))->update(['last_sent_at' => now()]);
        }
    }

    /**
     * The Web Push client. Protected so tests can replace delivery.
     */
    protected function client(): WebPush
    {
        return new WebPush(
            [
                'VAPID' => [
                    'subject' => config('services.webpush.subject') ?: 'mailto:'.config('mail.from.address'),
                    'publicKey' => config('services.webpush.public_key'),
                    'privateKey' => config('services.webpush.private_key'),
                ],
            ],
            // A day is long enough for a phone that was off overnight;
            // older updates are stale anyway.
            ['TTL' => 86400, 'urgency' => 'normal'],
            new Client(['timeout' => 5, 'connect_timeout' => 3]),
        );
    }
}
