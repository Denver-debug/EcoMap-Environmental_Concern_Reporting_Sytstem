<?php

namespace App\Support;

use Illuminate\Support\Facades\URL;

/**
 * Links in emails open the React application, which then calls the API.
 * Signatures are relative to the API path, so a link stays valid when the
 * request arrives through the frontend's proxy under another host name.
 */
final class FrontendLinks
{
    public static function url(string $path): string
    {
        return rtrim((string) config('ecomap.frontend_url'), '/').$path;
    }

    /**
     * A frontend page carrying the signature of an API route, for example
     * /verify-email/5/abc?expires=...&signature=... for
     * POST /api/auth/email/verify/5/abc.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function signed(string $route, array $parameters, int $minutes, string $frontendPath): string
    {
        $signed = URL::temporarySignedRoute($route, now()->addMinutes($minutes), $parameters, absolute: false);

        return self::url($frontendPath.'?'.parse_url($signed, PHP_URL_QUERY));
    }
}
