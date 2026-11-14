<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Rate limiters run before validation, so they read raw input. These keys
 * accept anything a client sends without failing.
 */
final class RateLimitKey
{
    /**
     * The submitted email address, normalized; empty when it is missing or
     * not a string (for example email[]=...), which validation then refuses.
     */
    public static function email(Request $request): string
    {
        $email = $request->input('email');

        return is_string($email) ? Str::transliterate(Str::lower(trim($email))) : '';
    }
}
