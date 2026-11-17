<?php

namespace App\Rules;

use App\Services\Turnstile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The browser passed Cloudflare Turnstile's "are you human" check.
 */
class TurnstileToken implements ValidationRule
{
    public const MESSAGE = 'We could not confirm you are human. Complete the check and try again.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! app(Turnstile::class)->verify(is_string($value) ? $value : null, request()->ip())) {
            $fail(self::MESSAGE);
        }
    }

    /**
     * Rules for a form field: required with a valid token while Turnstile
     * is configured, otherwise ignored.
     *
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return Turnstile::configured() ? ['required', 'string', new self] : ['nullable'];
    }
}
