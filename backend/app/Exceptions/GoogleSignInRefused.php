<?php

namespace App\Exceptions;

use Exception;

/**
 * Google confirmed who the user is, but EcoMap will not sign them in. The
 * reason is a short code the sign-in page turns into a message.
 */
class GoogleSignInRefused extends Exception
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Google sign-in refused: {$reason}");
    }

    /**
     * An expected answer, not an application error.
     */
    public function report(): bool
    {
        return true;
    }
}
