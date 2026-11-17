<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Traits\ApiResponses;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses actions that need a confirmed email address. Unlike Laravel's
 * built-in middleware it always answers in JSON: there is no server-side
 * "verify your email" page to redirect to.
 */
class EnsureEmailIsVerified
{
    use ApiResponses;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->hasVerifiedEmail()) {
            return $this->notAuthorized('Verify your email address to do this. Use the link we emailed you, or send a new one from the banner.');
        }

        return $next($request);
    }
}
