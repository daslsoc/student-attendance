<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * OPS-67: shared hosting logs have no response times, so log one line for any
 * request slower than app.slow_request_ms. Method, route name (or path) and
 * status only: never the query string (it can carry tokens), body or user data.
 */
class LogSlowRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        $response = $next($request);
        $ms = (int) round((hrtime(true) - $start) / 1_000_000);

        if ($ms > (int) config('app.slow_request_ms', 5000)) {
            Log::warning(sprintf(
                'Slow request: %s %s status=%d duration_ms=%d',
                $request->method(),
                $request->route()?->getName() ?: '/'.ltrim($request->path(), '/'),
                $response->getStatusCode(),
                $ms,
            ));
        }

        return $response;
    }
}
