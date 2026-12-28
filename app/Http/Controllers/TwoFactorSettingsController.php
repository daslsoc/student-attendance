<?php

namespace App\Http\Controllers;

use App\Services\TwoFactor;
use App\Support\ActivityLogger;
use App\Support\CurrentTeacher;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /two-factor: a teacher turns two-factor sign-in on or off for their own
 * account (OPS-11). Teachers who need it are sent here until it is on,
 * and can't turn it off.
 */
class TwoFactorSettingsController extends Controller
{
    public function show(Request $request): Response
    {
        $user = CurrentTeacher::get();
        $enabled = TwoFactor::isEnabled($user);
        $secret = $enabled ? null : TwoFactor::secret($user);

        // The page can show the secret or the recovery codes: never cache it.
        return response()->view('two-factor', [
            'enabled' => $enabled,
            'required' => TwoFactor::isRequired($user),
            'secret' => $secret,
            'otpauth' => $secret === null ? null : Totp::otpauthUri($secret, $user->email, (string) config('app.name')),
            'recoveryLeft' => $enabled ? TwoFactor::recoveryCodesLeft($user) : 0,
            'recoveryCodes' => $request->session()->get('two_factor_recovery_codes'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function setup(): RedirectResponse
    {
        $user = CurrentTeacher::get();
        if (! TwoFactor::isEnabled($user)) {
            TwoFactor::begin($user);
        }

        return redirect()->route('two-factor.settings');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = CurrentTeacher::get();
        if (TwoFactor::isEnabled($user)) {
            return redirect()->route('two-factor.settings');
        }
        $codes = TwoFactor::confirm($user, (string) $request->input('code', ''));
        if ($codes === null) {
            return back()->withErrors(['code' => 'That code is not right. Type the 6-digit code your authenticator app shows now.']);
        }

        ActivityLogger::adminAction('auth.2fa.enabled', 'Turned on two-factor sign-in', $user);

        return redirect()->route('two-factor.settings')
            ->with('message', 'Two-factor sign-in is on. Save your recovery codes now.')
            ->with('two_factor_recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = CurrentTeacher::get();
        if (TwoFactor::isRequired($user)) {
            return back()->withErrors(['code' => 'Two-factor sign-in is needed for your account, so it can\'t be turned off.']);
        }
        if (TwoFactor::verify($user, (string) $request->input('code', '')) === null) {
            return back()->withErrors(['code' => 'That code is not right. Type the newest code from your authenticator app.']);
        }

        TwoFactor::disable($user);
        ActivityLogger::adminAction('auth.2fa.disabled', 'Turned off two-factor sign-in', $user);

        return redirect()->route('two-factor.settings')->with('message', 'Two-factor sign-in is off.');
    }
}
