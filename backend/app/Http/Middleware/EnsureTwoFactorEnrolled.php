<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff tools stay closed until a staff account has set up two-factor
 * authentication (while the security.staff_two_factor setting is on). The
 * account itself, its settings, and two-factor setup stay reachable.
 */
class EnsureTwoFactorEnrolled
{
    public function __construct(private TwoFactor $twoFactor) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $this->twoFactor->requiredFor($user) && ! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Set up two-factor authentication in your account settings to use staff tools.',
                'code' => 'two_factor_required',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
