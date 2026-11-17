<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\SystemSettings;
use App\Traits\ApiResponses;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides a community feature an administrator has switched off (for
 * example "feature:challenges"). Staff keep access so they can manage it,
 * and nothing is deleted: switching it back on restores everything.
 */
class EnsureFeatureEnabled
{
    use ApiResponses;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();
        $staff = $user instanceof User && Gate::forUser($user)->any([Abilities::AccessMenro, Abilities::ViewDistrict, Abilities::ManagePlatform]);

        if (! $staff && ! app(SystemSettings::class)->enabled("features.{$feature}")) {
            return $this->error('This feature is turned off.', Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
