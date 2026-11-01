<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Traits\ApiResponses;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out and refuses suspended accounts, even mid-session.
 */
class EnsureUserIsActive
{
    use ApiResponses;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->isActive()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $this->notAuthorized('This account is suspended. Contact your MENRO office.');
        }

        return $next($request);
    }
}
