<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Controller;
use App\Services\TwoFactor;
use App\Support\ActivityLogger;
use App\Support\CurrentTeacher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * The second step of sign-in (OPS-11). AuthController marks the session
 * two_factor.pending when a teacher with 2FA on uses their sign-in link;
 * EnsureTwoFactor then keeps that session on this page until a code from
 * their authenticator app (or a recovery code) is accepted.
 */
class TwoFactorChallengeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($done = $this->notPending($request)) {
            return $done;
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        if ($done = $this->notPending($request)) {
            return $done;
        }

        $teacher = CurrentTeacher::get();
        $accountKey = 'two-factor:'.$teacher->id;
        if (RateLimiter::tooManyAttempts($accountKey, (int) config('two_factor.account_max_failures', 10))) {
            $minutes = (int) ceil(RateLimiter::availableIn($accountKey) / 60);

            return back()->withErrors(['code' => "Too many wrong codes for this account. Try again in {$minutes} minutes."]);
        }

        $method = TwoFactor::verify($teacher, (string) $request->input('code', ''));

        if ($method === null) {
            RateLimiter::hit($accountKey, 60 * (int) config('two_factor.lockout_minutes', 15));
            $attempts = (int) $request->session()->get(TwoFactor::SESSION_ATTEMPTS, 0) + 1;
            $request->session()->put(TwoFactor::SESSION_ATTEMPTS, $attempts);
            ActivityLogger::adminAction('auth.2fa.failure', "Wrong two-factor code ({$attempts})", $teacher);
            Log::warning('two-factor code failed', ['teacher_id' => $teacher->id, 'ip' => $request->ip()]);

            if ($attempts >= (int) config('two_factor.max_attempts', 5)) {
                $this->signOut($request);

                return redirect()->route('login.form')->withErrors('Too many wrong codes. Request a new sign-in link.');
            }

            return back()->withErrors(['code' => 'That code is not right. Type the newest code from your authenticator app.']);
        }

        RateLimiter::clear($accountKey);
        $request->session()->forget([TwoFactor::SESSION_PENDING, TwoFactor::SESSION_ATTEMPTS]);
        // A fresh session id now that sign-in is complete.
        $request->session()->migrate(true);
        ActivityLogger::adminAction('auth.2fa.success', 'Signed in with two-factor ('.$method.')', $teacher);

        $redirect = redirect()->route(AuthController::landingRoute($teacher));
        if ($method === 'recovery') {
            $left = TwoFactor::recoveryCodesLeft($teacher);
            $redirect->with('message', "You signed in with a recovery code. {$left} left. Set up two-factor sign-in again if you lost your phone.");
        }

        return $redirect;
    }

    /** "Not you? Cancel": end the half-signed-in session. */
    public function cancel(Request $request): RedirectResponse
    {
        $this->signOut($request);

        return redirect()->route('login.form');
    }

    /**
     * Not waiting for a code: go on. Also clears a stale wait when an
     * administrator reset the teacher's two-factor sign-in meanwhile; then
     * EnsureTwoFactor sends them to set it up again if it is required.
     */
    private function notPending(Request $request): ?RedirectResponse
    {
        $teacher = CurrentTeacher::get();
        if ($request->session()->get(TwoFactor::SESSION_PENDING) && TwoFactor::isEnabled($teacher)) {
            return null;
        }
        $request->session()->forget([TwoFactor::SESSION_PENDING, TwoFactor::SESSION_ATTEMPTS]);

        return redirect()->route(AuthController::landingRoute($teacher));
    }

    private function signOut(Request $request): void
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
