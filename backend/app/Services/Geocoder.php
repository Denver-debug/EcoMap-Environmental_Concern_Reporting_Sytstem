<?php

namespace App\Services;

use App\Exceptions\MapServiceUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Turns coordinates into a readable place name (reverse geocoding) using
 * Nominatim. Results are cached by rounded coordinates only (nothing that
 * identifies who asked), as Nominatim's usage policy requires, and calls
 * are spaced to its limit of one request per second.
 */
class Geocoder
{
    /**
     * @return array{label: string|null, display_name: string|null, attribution: string}
     *
     * @throws MapServiceUnavailable
     */
    public function reverse(float $latitude, float $longitude): array
    {
        if (config('ecomap.geocoding.driver') !== 'nominatim') {
            throw new MapServiceUnavailable('Address lookup is turned off.');
        }

        $key = sprintf('geocode:reverse:%.5f:%.5f', $latitude, $longitude);

        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        if (! RateLimiter::attempt('geocoder:nominatim', 1, fn () => true, 1)) {
            throw new MapServiceUnavailable('Address lookup is busy. Try again in a moment.');
        }

        $result = $this->lookup($latitude, $longitude);
        Cache::put($key, $result, now()->addDays((int) config('ecomap.geocoding.cache_days', 7)));

        return $result;
    }

    /**
     * @return array{label: string|null, display_name: string|null, attribution: string}
     *
     * @throws MapServiceUnavailable
     */
    private function lookup(float $latitude, float $longitude): array
    {
        try {
            $response = Http::baseUrl((string) config('ecomap.geocoding.url'))
                ->timeout((int) config('ecomap.geocoding.timeout', 8))
                ->withUserAgent((string) config('ecomap.http_user_agent'))
                ->acceptJson()
                ->get('/reverse', [
                    'format' => 'jsonv2',
                    'lat' => $latitude,
                    'lon' => $longitude,
                    'zoom' => 18,
                    'addressdetails' => 1,
                ]);
        } catch (ConnectionException) {
            throw new MapServiceUnavailable('Address lookup is unavailable right now.');
        }

        if (! $response->successful()) {
            throw new MapServiceUnavailable('Address lookup is unavailable right now.');
        }

        $attribution = (string) config('ecomap.geocoding.attribution');

        // Open water or unmapped areas: a valid answer with no place name.
        if ($response->json('error') !== null) {
            return ['label' => null, 'display_name' => null, 'attribution' => $attribution];
        }

        /** @var array<string, string> $address */
        $address = (array) $response->json('address', []);
        $displayName = $response->json('display_name');

        return [
            'label' => $this->label($address) ?? (is_string($displayName) ? $displayName : null),
            'display_name' => is_string($displayName) ? $displayName : null,
            'attribution' => $attribution,
        ];
    }

    /**
     * A short label, street to province, without postcode or country.
     *
     * @param  array<string, string>  $address
     */
    private function label(array $address): ?string
    {
        $street = trim(($address['house_number'] ?? '').' '.($address['road'] ?? ''));
        $parts = array_filter([
            $street,
            $address['neighbourhood'] ?? $address['hamlet'] ?? $address['village'] ?? $address['suburb'] ?? $address['quarter'] ?? null,
            $address['town'] ?? $address['city'] ?? $address['municipality'] ?? null,
            $address['state'] ?? $address['province'] ?? $address['region'] ?? null,
        ]);

        $parts = array_values(array_unique($parts));

        return $parts === [] ? null : mb_substr(implode(', ', $parts), 0, 255);
    }
}
