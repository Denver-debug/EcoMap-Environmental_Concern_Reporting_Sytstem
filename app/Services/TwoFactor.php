<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Authenticator app codes (TOTP, RFC 6238) and single-use recovery codes.
 * The secret is stored encrypted; recovery codes only as keyed hashes. A
 * code is accepted once: the time step it was valid for is remembered.
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $engine) {}

    /**
     * Staff accounts must use two-factor while a system administrator
     * keeps the security.staff_two_factor setting on.
     */
    public function requiredFor(User $user): bool
    {
        return $user->isStaffMember() && app(SystemSettings::class)->enabled('security.staff_two_factor');
    }

    /**
     * Whether signing in asks for a code after the password (or Google).
     * Residents who turned it on are always asked; staff only while the
     * requirement is on, so switching it off skips their code step too.
     */
    public function challengesSignIn(User $user): bool
    {
        return $user->hasTwoFactorEnabled() && (! $user->isStaffMember() || $this->requiredFor($user));
    }

    /**
     * Start (or restart) setup with a new secret. Two-factor is not on
     * until confirm() receives a code from the app.
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function begin(User $user): array
    {
        $user->forceFill([
            'two_factor_secret' => $this->engine->generateSecretKey(32),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return $this->setup($user);
    }

    /**
     * What the app needs: the secret, as a QR code and as text.
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function setup(User $user): array
    {
        $issuer = (string) app(SystemSettings::class)->get('branding.name');
        $url = $this->engine->getQRCodeUrl($issuer, $user->email, (string) $user->two_factor_secret);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        return [
            'secret' => (string) $user->two_factor_secret,
            'otpauth_url' => $url,
            // Without the XML declaration, so it can be placed inline.
            'qr_svg' => trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg)),
        ];
    }

    /**
     * Turn two-factor on with a first code from the app.
     *
     * @return list<string>|null the recovery codes (shown once), or null when the code is wrong
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null || ! $this->verify($user, $code)) {
            return null;
        }

        $codes = $this->regenerateRecoveryCodes($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $codes;
    }

    /**
     * Whether the code is the current one from the user's app (allowing for
     * 30 seconds of clock drift either way) and was not used before.
     */
    public function verify(User $user, string $code): bool
    {
        $code = (string) preg_replace('/\s+/', '', $code);

        if ($user->two_factor_secret === null || preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $step = $this->engine->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_step, 1);

        if ($step === false) {
            return false;
        }

        // Recorded in one statement, so two requests cannot both use the same code.
        $claimed = User::query()->whereKey($user->id)
            ->where(fn ($query) => $query->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]);

        if ($claimed === 0) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => $step])->syncOriginalAttribute('two_factor_last_step');

        return true;
    }

    /**
     * Use a recovery code instead of an app code; each works once.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = $this->hash($code);

        return DB::transaction(function () use ($user, $hash) {
            $fresh = User::query()->whereKey($user->id)->lockForUpdate()->first();

            if ($fresh === null) {
                return false;
            }

            $codes = $fresh->two_factor_recovery_codes ?? [];
            $index = array_search(true, array_map(fn (string $stored) => hash_equals($stored, $hash), $codes), true);

            if ($index === false) {
                return false;
            }

            unset($codes[$index]);
            $fresh->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
            $user->setRawAttributes($fresh->getAttributes(), true);

            return true;
        });
    }

    /**
     * Replace the recovery codes; the old ones stop working.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, self::RECOVERY_CODES));

        $user->forceFill(['two_factor_recovery_codes' => array_map(fn (string $code) => $this->hash($code), $codes)])->save();

        return $codes;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /** Keyed with the application key, like password reset codes. */
    private function hash(string $code): string
    {
        return hash_hmac('sha256', Str::lower(trim($code)), (string) config('app.key'));
    }
}
