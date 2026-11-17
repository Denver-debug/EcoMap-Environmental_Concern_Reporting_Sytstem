<?php

namespace App\Services;

use App\Exceptions\GoogleSignInRefused;
use App\Support\GoogleIdentity;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Verifies the ID token the browser receives from Firebase Authentication
 * after "Continue with Google", as Firebase documents for third-party
 * servers: an RS256 signature by one of Google's securetoken keys, issued
 * for this project, unexpired, and signed in through Google.
 */
class FirebaseTokens
{
    public const KEYS_URL = 'https://www.googleapis.com/service_accounts/v1/jwk/securetoken@system.gserviceaccount.com';

    private const CACHE_KEY = 'firebase.securetoken.jwks';

    /** Clock difference tolerated between Google and this server. */
    private const LEEWAY_SECONDS = 60;

    /**
     * Whether the server has a Firebase project; Google sign-in is hidden otherwise.
     */
    public static function configured(): bool
    {
        return filled(config('services.firebase.project_id')) && filled(config('services.firebase.api_key'));
    }

    /**
     * The Firebase web configuration the browser needs (all public values).
     *
     * @return array{api_key: string, auth_domain: string, project_id: string}|null
     */
    public static function webConfig(): ?array
    {
        if (! self::configured()) {
            return null;
        }

        $projectId = (string) config('services.firebase.project_id');

        return [
            'api_key' => (string) config('services.firebase.api_key'),
            'auth_domain' => (string) (config('services.firebase.auth_domain') ?: $projectId.'.firebaseapp.com'),
            'project_id' => $projectId,
        ];
    }

    /**
     * @throws GoogleSignInRefused when the token is not a valid Google sign-in for this project
     */
    public function verify(string $idToken): GoogleIdentity
    {
        $projectId = (string) config('services.firebase.project_id');

        try {
            $previousLeeway = JWT::$leeway;
            JWT::$leeway = self::LEEWAY_SECONDS;

            try {
                $claims = (array) JWT::decode($idToken, $this->keysFor($idToken));
            } finally {
                JWT::$leeway = $previousLeeway;
            }
        } catch (Throwable $exception) {
            // Google's keys could not be fetched: a server problem worth a
            // log entry, unlike an invalid or expired token.
            if ($exception instanceof ConnectionException || $exception instanceof RequestException) {
                report($exception);
            }

            throw new GoogleSignInRefused('google_failed');
        }

        $firebase = (array) ($claims['firebase'] ?? []);
        $identities = (array) ($firebase['identities'] ?? []);
        $googleIds = (array) ($identities['google.com'] ?? []);
        $googleId = (string) ($googleIds[0] ?? '');
        $subject = (string) ($claims['sub'] ?? '');

        $valid = $projectId !== ''
            && ($claims['aud'] ?? null) === $projectId
            && ($claims['iss'] ?? null) === 'https://securetoken.google.com/'.$projectId
            && $subject !== '' && strlen($subject) <= 128
            && (int) ($claims['auth_time'] ?? PHP_INT_MAX) <= time() + self::LEEWAY_SECONDS
            && ($firebase['sign_in_provider'] ?? null) === 'google.com'
            && $googleId !== '';

        if (! $valid) {
            throw new GoogleSignInRefused('google_failed');
        }

        return new GoogleIdentity(
            id: $googleId,
            email: Str::lower(trim((string) ($claims['email'] ?? ''))),
            emailVerified: ($claims['email_verified'] ?? false) === true,
            name: isset($claims['name']) ? (string) $claims['name'] : null,
            avatar: isset($claims['picture']) ? (string) $claims['picture'] : null,
        );
    }

    /**
     * Google's current signing keys, fetched again when the token names a
     * key the cached set does not have (Google rotates them).
     *
     * @return array<string, Key>
     */
    private function keysFor(string $idToken): array
    {
        $keys = Cache::get(self::CACHE_KEY);
        $kid = $this->keyId($idToken);
        $cachedIds = is_array($keys) ? array_column((array) ($keys['keys'] ?? []), 'kid') : [];

        if (! is_array($keys) || ($kid !== null && ! in_array($kid, $cachedIds, true))) {
            $keys = $this->fetchKeys();
        }

        return JWK::parseKeySet($keys, 'RS256');
    }

    /**
     * @return array<string, mixed> the JWK set, cached for as long as Google allows
     */
    private function fetchKeys(): array
    {
        $response = Http::timeout(5)->acceptJson()->get(self::KEYS_URL)->throw();
        $keys = $response->json();

        if (! is_array($keys) || ! isset($keys['keys'])) {
            throw new GoogleSignInRefused('google_failed');
        }

        preg_match('/max-age=(\d+)/', (string) $response->header('Cache-Control'), $maxAge);
        Cache::put(self::CACHE_KEY, $keys, max(60, (int) ($maxAge[1] ?? 3600)));

        return $keys;
    }

    private function keyId(string $idToken): ?string
    {
        $header = json_decode((string) base64_decode(strtr(Str::before($idToken, '.'), '-_', '+/')), true);

        return is_array($header) && is_string($header['kid'] ?? null) ? $header['kid'] : null;
    }
}
