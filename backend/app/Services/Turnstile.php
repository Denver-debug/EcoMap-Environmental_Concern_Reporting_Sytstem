<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cloudflare Turnstile: checks the token the widget produced in the
 * browser. When the keys are not configured, nothing is checked.
 */
class Turnstile
{
    public static function configured(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    /**
     * The public key the widget needs; null while Turnstile is off.
     */
    public static function siteKey(): ?string
    {
        return self::configured() ? (string) config('services.turnstile.site_key') : null;
    }

    /**
     * Whether Cloudflare confirms the token. Fails closed: a token that
     * cannot be checked (network error, timeout) does not pass.
     */
    public function verify(?string $token, ?string $ip = null): bool
    {
        if (! self::configured()) {
            return true;
        }

        if ($token === null || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post((string) config('services.turnstile.verify_url'), array_filter([
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));

            return $response->successful() && $response->json('success') === true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
