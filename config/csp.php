<?php

/*
 | Content-Security-Policy (OPS-17). See docs/csp.md.
 |
 | The base policy lives in App\Http\Middleware\SecurityHeaders. 'extra' adds
 | sources per directive, so a vendor can be allowed without a code change:
 | CSP_EXTRA_SCRIPT_SRC="https://example.com,https://other.example" etc.
 */

$list = fn (string $name): array => array_values(array_filter(array_map('trim', explode(',', (string) env($name, '')))));

return [
    'enabled' => (bool) env('CSP_ENABLED', true),

    // 'report-only' (default: browsers report but block nothing) or 'enforce'.
    'mode' => env('CSP_MODE', 'report-only'),

    // Where browsers POST violation reports (see CspReportController).
    'report_uri' => '/csp-report',

    'extra' => [
        'script-src' => array_merge([], $list('CSP_EXTRA_SCRIPT_SRC')),
        'style-src' => array_merge([], $list('CSP_EXTRA_STYLE_SRC')),
        'img-src' => array_merge([], $list('CSP_EXTRA_IMG_SRC')),
        'font-src' => array_merge([], $list('CSP_EXTRA_FONT_SRC')),
        'connect-src' => array_merge([], $list('CSP_EXTRA_CONNECT_SRC')),
        'form-action' => array_merge([], $list('CSP_EXTRA_FORM_ACTION')),
    ],
];
