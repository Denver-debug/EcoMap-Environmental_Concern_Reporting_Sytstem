<?php

namespace App\Providers;

use App\Enums\RoleSlug;
use App\Models\Challenge;
use App\Models\ConcernEvidence;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Policies\V1\ChallengePolicy;
use App\Policies\V1\ConcernEvidencePolicy;
use App\Policies\V1\EnvironmentalConcernPolicy;
use App\Policies\V1\UserPolicy;
use App\Services\SystemSettings;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Settings are memoized per request; scoped keeps queue workers fresh.
        $this->app->scoped(SystemSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureAuthorization();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            Str::transliterate(Str::lower($request->string('email')->toString()).'|'.$request->ip()),
        ));

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('reports', fn (Request $request) => Limit::perHour(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('workflow', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('routing', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('geocode', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }

    /**
     * Area-level gates. Record-level rules live in app/Policies/V1, which
     * is outside Laravel's naming convention, so each policy is registered.
     */
    protected function configureAuthorization(): void
    {
        Gate::policy(Challenge::class, ChallengePolicy::class);
        Gate::policy(ConcernEvidence::class, ConcernEvidencePolicy::class);
        Gate::policy(EnvironmentalConcern::class, EnvironmentalConcernPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        Gate::define('manage-platform', fn (User $user) => $user->isSystemAdmin());

        Gate::define('view-district', fn (User $user) => $user->hasRole(RoleSlug::SystemAdmin, RoleSlug::DistrictAdmin));

        Gate::define('access-menro', fn (User $user) => $user->hasRole(RoleSlug::SystemAdmin, RoleSlug::MenroAdmin, RoleSlug::MenroStaff));

        Gate::define('manage-office', fn (User $user) => $user->hasRole(RoleSlug::SystemAdmin, RoleSlug::MenroAdmin));

        Gate::define('view-analytics', fn (User $user) => $user->hasRole(RoleSlug::SystemAdmin, RoleSlug::DistrictAdmin, RoleSlug::MenroAdmin, RoleSlug::MenroStaff));
    }
}
