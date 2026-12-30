<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers plus a Content-Security-Policy that is report-only
 * until config/csp.php says 'enforce' (OPS-17). See docs/csp.md.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $cspOn = (bool) config('csp.enabled');

        // The nonce must exist before the view renders so @vite and inline
        // <script nonce="{{ Vite::cspNonce() }}"> tags can carry it.
        $nonce = $cspOn ? Vite::useCspNonce() : null;

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        // Only advertise HSTS over real HTTPS so local http dev is unaffected.
        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        if ($cspOn) {
            $enforce = config('csp.mode') === 'enforce';
            // One header, never both.
            $response->headers->set(
                $enforce ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only',
                $this->policy($nonce)
            );
            $response->headers->set(
                'Reporting-Endpoints',
                'csp="'.$request->getSchemeAndHttpHost().config('csp.report_uri').'"'
            );
        }

        return $response;
    }

    /** Build the policy string for this response's nonce. */
    private function policy(string $nonce): string
    {
        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
        ];

        foreach ((array) config('csp.extra', []) as $directive => $sources) {
            if (isset($directives[$directive])) {
                $directives[$directive] = array_values(array_unique(array_merge($directives[$directive], (array) $sources)));
            }
        }

        $parts = [];
        foreach ($directives as $name => $sources) {
            $parts[] = $name.' '.implode(' ', $sources);
        }
        $parts[] = 'report-uri '.config('csp.report_uri');
        $parts[] = 'report-to csp';

        return implode('; ', $parts);
    }
}
