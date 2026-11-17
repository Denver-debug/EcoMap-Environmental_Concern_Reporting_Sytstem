<?php

namespace App\Support;

/**
 * The Google account behind a verified Firebase sign-in. `id` is Google's
 * own account ID (the OpenID "sub"), so accounts linked before EcoMap used
 * Firebase keep matching.
 */
final readonly class GoogleIdentity
{
    public function __construct(
        public string $id,
        public string $email,
        public bool $emailVerified,
        public ?string $name = null,
        public ?string $avatar = null,
    ) {}
}
