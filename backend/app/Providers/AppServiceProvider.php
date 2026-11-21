<?php

namespace App\Providers;

use App\Models\Challenge;
use App\Models\ConcernEvidence;
use App\Models\EcoEvent;
use App\Models\EnvironmentalConcern;
use App\Models\GalleryPost;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Policies\V1\ChallengePolicy;
use App\Policies\V1\ConcernEvidencePolicy;
use App\Policies\V1\EcoEventPolicy;
use App\Policies\V1\EnvironmentalConcernPolicy;
use App\Policies\V1\GalleryPostPolicy;
use App\Policies\V1\RewardPolicy;
use App\Policies\V1\UserPolicy;
use App\Services\PushNotifications;
use App\Services\SignIn;
use App\Services\SystemSettings;
use App\Support\FrontendLinks;
use App\Support\RateLimitKey;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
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

        // One outbox per request or job, sent after the response.
        $this->app->scoped(PushNotifications::class);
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

        // The same rules in every environment; see config/auth.php.
        Password::defaults(function (): Password {
            $rule = Password::min((int) config('auth.password_policy.min_length'))
                ->max((int) config('auth.password_policy.max_length'))
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();

            return config('auth.password_policy.breach_check') ? $rule->uncompromised() : $rule;
        });
    }

    protected function configureRateLimiting(): void
    {
        // Per address and device, plus a ceiling per device across addresses
        // (credential stuffing). Repeated failures for one address are
        // handled in SessionController, whichever devices they come from.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('pair:'.RateLimitKey::email($request).'|'.$request->ip()),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Limited per address too, whether or not an account uses it, so
        // nobody can flood an inbox and the limit reveals nothing.
        RateLimiter::for('password-reset-send', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perHour(5)->by('email:'.RateLimitKey::email($request)),
        ]);

        // Separate from sending, so asking for codes never uses up guesses
        // (or the reverse). Each code also allows only five guesses.
        RateLimiter::for('password-reset-verify', fn (Request $request) => Limit::perMinute(10)->by('ip:'.$request->ip()));

        RateLimiter::for('verification', fn (Request $request) => [
            Limit::perMinute(1)->by('minute:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
            Limit::perHour(6)->by('hour:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
        ]);

        RateLimiter::for('verification-link', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('oauth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Confirmation links for a new email address: room to fix a typo, not to spam.
        RateLimiter::for('email-change', fn (Request $request) => [
            Limit::perMinute(3)->by('minute:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
            Limit::perHour(10)->by('hour:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
        ]);

        // Invitations and password reset emails sent by administrators:
        // per administrator, and per recipient so no inbox gets flooded.
        RateLimiter::for('account-email', function (Request $request) {
            $target = $request->route('user');
            $targetKey = $target instanceof User ? $target->getKey() : (is_scalar($target) ? $target : 'none');

            return [
                Limit::perMinute(10)->by('actor:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
                Limit::perHour(5)->by('target:'.$targetKey),
            ];
        });

        // Authenticator codes after the password step, per waiting sign-in.
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by('2fa:'.(SignIn::pendingId($request) ?? $request->ip())));

        // Password guesses while confirming a sensitive action.
        RateLimiter::for('confirm', fn (Request $request) => Limit::perMinute(5)->by('confirm:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('reports', fn (Request $request) => Limit::perHour(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('gallery', fn (Request $request) => Limit::perHour(12)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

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
        Gate::policy(EcoEvent::class, EcoEventPolicy::class);
        Gate::policy(EnvironmentalConcern::class, EnvironmentalConcernPolicy::class);
        Gate::policy(GalleryPost::class, GalleryPostPolicy::class);
        Gate::policy(Reward::class, RewardPolicy::class);
        Gate::policy(RewardRedemption::class, RewardPolicy::class);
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

            return FrontendLinks::signed(
                'api.auth.verification.verify',
                ['id' => $id, 'hash' => $hash],
                (int) config('auth.verification.expire', 1440),
                "/verify-email/{$id}/{$hash}",
            );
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
}
