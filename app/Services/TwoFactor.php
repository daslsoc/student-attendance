<?php

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Two-factor sign-in state for one user (OPS-11, the same design as pebl's
 * TRANSCO-12 and student-registration). Every write to the two_factor_* columns goes through here.
 *
 * The secret and the recovery-code hashes are encrypted with APP_KEY, so a
 * database dump alone can't mint codes. Recovery codes are stored as sha256
 * hashes (they are 10 random characters, so a slow hash adds nothing) and
 * each works once.
 */
final class TwoFactor
{
    /** Sign-in link used, code not yet: only the code page works. */
    public const SESSION_PENDING = 'two_factor.pending';

    public const SESSION_ATTEMPTS = 'two_factor.attempts';

    public static function isEnabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null;
    }

    /** True when this user's role (or the school's setting) needs 2FA on. */
    public static function isRequired(User $user): bool
    {
        if (config('two_factor.required_for_everyone')) {
            return true;
        }
        if (! config('two_factor.required_for_admins')) {
            return false;
        }
        foreach ((array) config('two_factor.required_atoms') as $atom) {
            if ($user->hasPermission($atom)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Start (or restart) enrolment: a fresh secret, not yet active. 2FA
     * stays off until confirm() gets a code made from this secret.
     */
    public static function begin(User $user): string
    {
        $secret = Totp::newSecret();
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return $secret;
    }

    /** The pending or active secret, for the enrolment QR code. */
    public static function secret(User $user): ?string
    {
        return $user->two_factor_secret === null ? null : Crypt::decryptString($user->two_factor_secret);
    }

    /**
     * Finish enrolment with a first code. Returns the recovery codes to
     * show once, or null when the code doesn't match.
     *
     * @return list<string>|null
     */
    public static function confirm(User $user, string $code): ?array
    {
        $secret = self::secret($user);
        if ($secret === null) {
            return null;
        }
        $step = Totp::verify($secret, self::digits($code), null);
        if ($step === null) {
            return null;
        }

        $codes = [];
        for ($i = 0; $i < (int) config('two_factor.recovery_codes', 8); $i++) {
            $codes[] = strtolower(Str::random(5).'-'.Str::random(5));
        }

        $user->forceFill([
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_map(fn ($c) => hash('sha256', $c), $codes))),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();

        return $codes;
    }

    /**
     * Check a sign-in code: a 6-digit authenticator code, or one of the
     * recovery codes (used up). Returns 'code', 'recovery' or null.
     */
    public static function verify(User $user, string $input): ?string
    {
        $user->refresh();
        if (! self::isEnabled($user) || $user->two_factor_secret === null) {
            return null;
        }

        $lastStep = $user->two_factor_last_step !== null ? (int) $user->two_factor_last_step : null;
        $step = Totp::verify(Crypt::decryptString($user->two_factor_secret), self::digits($input), $lastStep);
        if ($step !== null) {
            // Only move forward, in one statement: two requests racing with
            // the same code can't both succeed.
            $moved = User::query()->whereKey($user->getKey())
                ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
                ->update(['two_factor_last_step' => $step]);

            return $moved === 1 ? 'code' : null;
        }

        $hashes = $user->two_factor_recovery_codes === null ? [] : (array) json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true);
        $index = array_search(hash('sha256', strtolower(trim($input))), $hashes, true);
        if ($index === false) {
            return null;
        }
        unset($hashes[$index]);
        // Compare-and-swap on the stored list: two requests racing with the
        // same recovery code can't both use it.
        $used = User::query()->whereKey($user->getKey())
            ->where('two_factor_recovery_codes', $user->two_factor_recovery_codes)
            ->update(['two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashes)))]);
        $user->refresh();

        return $used === 1 ? 'recovery' : null;
    }

    public static function recoveryCodesLeft(User $user): int
    {
        return $user->two_factor_recovery_codes === null ? 0 : count((array) json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true));
    }

    /** Turn 2FA off (the user, or an administrator's reset). */
    public static function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /** "123 456" and "123456" are the same code. */
    private static function digits(string $input): string
    {
        return preg_replace('/\s+/', '', $input);
    }
}
