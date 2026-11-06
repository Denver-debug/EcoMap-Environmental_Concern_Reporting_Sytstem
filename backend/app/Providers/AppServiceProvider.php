<?php

namespace App\Providers;

use App\Models\Challenge;
use App\Models\ConcernEvidence;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Policies\V1\ChallengePolicy;
use App\Policies\V1\ConcernEvidencePolicy;
use App\Policies\V1\EnvironmentalConcernPolicy;
use App\Policies\V1\UserPolicy;
use App\Services\SystemSettings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        $this->configureAuthenticationLinks();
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

        // Limited per address too, whether or not an account uses it, so
        // nobody can flood an inbox and the limit reveals nothing.
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perHour(5)->by('email:'.Str::transliterate(Str::lower($request->string('email')->toString()))),
        ]);

        RateLimiter::for('verification', fn (Request $request) => [
            Limit::perMinute(1)->by('minute:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
            Limit::perHour(6)->by('hour:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
        ]);

        RateLimiter::for('verification-link', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('oauth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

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

        Abilities::define();
    }

    /**
     * The link in verification emails opens the React application, which
     * then calls the API. The signature is relative to the API path, so it
     * stays valid when the request arrives through the frontend's proxy
     * under another host name. (Password resets email a code instead; see
     * PasswordResetCodes.)
     */
    protected function configureAuthenticationLinks(): void
    {
        VerifyEmail::createUrlUsing(function (User $user): string {
            $id = $user->getKey();
            $hash = sha1($user->getEmailForVerification());

            $signed = URL::temporarySignedRoute(
                'api.auth.verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 1440)),
                ['id' => $id, 'hash' => $hash],
                absolute: false,
            );

            return $this->frontendUrl("/verify-email/{$id}/{$hash}?".parse_url($signed, PHP_URL_QUERY));
        });

        // The email carries the platform's name, not the framework's defaults.
        VerifyEmail::toMailUsing(function (User $user, string $url): MailMessage {
            $name = (string) app(SystemSettings::class)->get('branding.name');
            $hours = max(1, intdiv((int) config('auth.verification.expire', 1440), 60));

            return (new MailMessage)
                ->subject("Confirm your email for {$name}")
                ->greeting('Hello '.Str::before(trim($user->name), ' ').',')
                ->line("Confirm this email address to report environmental concerns and join missions on {$name}.")
                ->action('Confirm email address', $url)
                ->line("The link works for {$hours} hours. If you did not create an account, you can ignore this email.");
        });
    }

    private function frontendUrl(string $path): string
    {
        return rtrim((string) config('ecomap.frontend_url'), '/').$path;
    }
}
