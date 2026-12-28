<?php

namespace App\Http\Middleware;

use App\Services\TwoFactor;
use App\Support\CurrentTeacher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor gate for the signed-in area (OPS-11, the same design as
 * student-registration). Runs after EnsureTeacherAuthenticated on the whole
 * group, so no page can miss it.
 *
 *  - Sign-in link used but no code yet: only the code page works.
 *  - 2FA is required and isn't on: only the two-factor settings page works.
 *    Checked on every request, so a role change is caught at once.
 */
class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $teacher = CurrentTeacher::get();
        if ($teacher === null) {
            return $next($request);
        }

        if ($request->session()->get(TwoFactor::SESSION_PENDING)) {
            return $request->routeIs('two-factor.challenge*')
                ? $next($request)
                : redirect()->route('two-factor.challenge');
        }

        if ($request->routeIs('two-factor.challenge*')) {
            return redirect()->to('/');
        }

        if (! TwoFactor::isEnabled($teacher) && TwoFactor::isRequired($teacher) && ! $request->routeIs('two-factor.settings*')) {
            return redirect()->route('two-factor.settings')
                ->with('message', 'Two-factor sign-in is needed for your account. Set it up to continue.');
        }

        return $next($request);
    }
}
