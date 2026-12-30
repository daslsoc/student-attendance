<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives Content-Security-Policy violation reports from browsers (OPS-17).
 *
 * Unauthenticated and CSRF-exempt by nature, so it is defensive: small bodies
 * only, JSON only, a handful of reports per request, and every field it logs
 * is reduced (no query strings, no cookies, no script samples beyond a stub),
 * stripped of control characters and truncated, so a hostile report cannot
 * forge log lines or fill the disk.
 */
class CspReportController extends Controller
{
    public const MAX_BYTES = 16384;

    private const MAX_REPORTS = 20;

    private const FIELD_LIMIT = 200;

    public function __invoke(Request $request): Response
    {
        $raw = $request->getContent();

        if (strlen($raw) > self::MAX_BYTES) {
            return response('', 413);
        }

        $data = json_decode($raw, true);

        if (! is_array($data)) {
            return response('', 400);
        }

        if (isset($data['csp-report']) && is_array($data['csp-report'])) {
            // Legacy format (report-uri): {"csp-report": {...}}
            $bodies = [$data['csp-report']];
        } elseif (array_is_list($data)) {
            // Reporting API format (report-to): [{"type": "csp-violation", "body": {...}}]
            $bodies = [];
            foreach ($data as $item) {
                if (is_array($item) && ($item['type'] ?? null) === 'csp-violation' && is_array($item['body'] ?? null)) {
                    $bodies[] = $item['body'];
                }
            }
        } else {
            return response('', 400);
        }

        foreach (array_slice($bodies, 0, self::MAX_REPORTS) as $body) {
            Log::channel('csp')->info('csp-violation', $this->reduce($body));
        }

        return response('', 204);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, string|int>
     */
    private function reduce(array $body): array
    {
        $directive = $body['effective-directive'] ?? $body['effectiveDirective']
            ?? $body['violated-directive'] ?? $body['violatedDirective'] ?? '';
        $line = $body['line-number'] ?? $body['lineNumber'] ?? 0;

        return [
            'document' => $this->path($body['document-uri'] ?? $body['documentURL'] ?? ''),
            'directive' => $this->clean($directive),
            'blocked' => $this->blocked($body['blocked-uri'] ?? $body['blockedURL'] ?? ''),
            'source' => $this->path($body['source-file'] ?? $body['sourceFile'] ?? ''),
            'line' => is_numeric($line) ? (int) $line : 0,
            'disposition' => $this->clean($body['disposition'] ?? ''),
        ];
    }

    /** The path of a URL: no scheme, host, query or fragment. */
    private function path(mixed $value): string
    {
        $value = $this->clean($value, 2000);
        $path = parse_url($value, PHP_URL_PATH);

        return $this->clean(is_string($path) ? $path : '');
    }

    /** scheme://host for real URLs, or a keyword such as inline, eval, data. */
    private function blocked(mixed $value): string
    {
        $value = $this->clean($value, 2000);

        if ($value === '') {
            return '(none)';
        }

        if (preg_match('/^(data|blob|about|filesystem):/i', $value, $m)) {
            return strtolower($m[1]);
        }

        $parts = parse_url($value);
        if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
            return $this->clean(strtolower($parts['scheme']).'://'.strtolower($parts['host']));
        }

        // Keywords: inline, eval, wasm-eval, trusted-types-policy, self...
        return $this->clean(strtolower($value));
    }

    /** Strip control characters (log forging) and truncate. */
    private function clean(mixed $value, int $limit = self::FIELD_LIMIT): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $value = mb_scrub((string) $value);
        $value = preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\x{2028}\x{2029}]+/u', ' ', $value) ?? '';

        return mb_substr(trim($value), 0, $limit);
    }
}
