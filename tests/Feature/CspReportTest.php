<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * OPS-17: the /csp-report endpoint and `csp:summary`.
 */
class CspReportTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/csp-test-'.uniqid();
        mkdir($this->dir);
        config(['logging.channels.csp.path' => $this->dir.'/csp.log']);
        Log::forgetChannel('csp');
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('csp');
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function logged(): string
    {
        return implode("\n", array_map('file_get_contents', glob($this->dir.'/csp*.log') ?: []));
    }

    private function report(string $json, string $type = 'application/csp-report')
    {
        return $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => $type], $json);
    }

    private function legacy(array $over = []): string
    {
        return json_encode(['csp-report' => array_merge([
            'document-uri' => 'https://school.test/registration?token=SECRET#frag',
            'effective-directive' => 'script-src-attr',
            'violated-directive' => 'script-src-attr',
            'blocked-uri' => 'inline',
            'source-file' => 'https://school.test/admin/users?x=1',
            'line-number' => 42,
            'disposition' => 'report',
            'script-sample' => str_repeat('A', 500),
        ], $over)]);
    }

    public function test_legacy_report_returns_204_and_logs_one_sanitised_line(): void
    {
        $this->report($this->legacy())->assertNoContent();

        $log = $this->logged();
        $this->assertSame(1, substr_count($log, 'csp-violation'));
        $this->assertStringContainsString('"document":"/registration"', $log);
        $this->assertStringContainsString('"directive":"script-src-attr"', $log);
        $this->assertStringContainsString('"blocked":"inline"', $log);
        $this->assertStringContainsString('"source":"/admin/users"', $log);
        $this->assertStringContainsString('"line":42', $log);
        $this->assertStringContainsString('"disposition":"report"', $log);
        $this->assertStringNotContainsString('SECRET', $log);
        $this->assertStringNotContainsString('AAAA', $log);
    }

    public function test_blocked_uri_is_reduced_to_scheme_and_host(): void
    {
        $this->report($this->legacy(['blocked-uri' => 'https://evil.example/path/x.js?k=v']))->assertNoContent();

        $log = $this->logged();
        $this->assertStringContainsString('"blocked":"https://evil.example"', $log);
        $this->assertStringNotContainsString('x.js', $log);
    }

    public function test_data_and_eval_keywords_are_kept(): void
    {
        $this->report($this->legacy(['blocked-uri' => 'data:image/png;base64,AAAA']))->assertNoContent();
        $this->report($this->legacy(['blocked-uri' => 'eval']))->assertNoContent();

        $log = $this->logged();
        $this->assertStringContainsString('"blocked":"data"', $log);
        $this->assertStringContainsString('"blocked":"eval"', $log);
        $this->assertStringNotContainsString('base64', $log);
    }

    public function test_reporting_api_array_returns_204_and_logs_each(): void
    {
        $body = json_encode([
            ['type' => 'csp-violation', 'body' => ['documentURL' => 'https://school.test/help?a=b', 'effectiveDirective' => 'img-src', 'blockedURL' => 'https://cdn.test/a.png', 'sourceFile' => null, 'lineNumber' => 3, 'disposition' => 'report']],
            ['type' => 'deprecation', 'body' => ['id' => 'x']],
            ['type' => 'csp-violation', 'body' => ['documentURL' => 'https://school.test/', 'effectiveDirective' => 'style-src-elem', 'blockedURL' => 'inline', 'disposition' => 'report']],
        ]);

        $this->report($body, 'application/reports+json')->assertNoContent();

        $log = $this->logged();
        $this->assertSame(2, substr_count($log, 'csp-violation'));
        $this->assertStringContainsString('"document":"/help"', $log);
        $this->assertStringContainsString('"blocked":"https://cdn.test"', $log);
        $this->assertStringNotContainsString('a=b', $log);
    }

    public function test_newlines_and_control_characters_cannot_forge_log_lines(): void
    {
        $this->report($this->legacy([
            'effective-directive' => "script-src\n[2026-01-01 00:00:00] production.ERROR: forged\x00\x1b[31m",
            'blocked-uri' => 'inline',
        ]))->assertNoContent();

        $lines = array_filter(explode("\n", $this->logged()));
        $this->assertCount(1, $lines);
        $this->assertStringNotContainsString("\x1b", $this->logged());
    }

    public function test_fields_are_truncated_to_200_characters(): void
    {
        $this->report($this->legacy(['effective-directive' => str_repeat('d', 1000)]))->assertNoContent();

        $this->assertStringContainsString('"directive":"'.str_repeat('d', 200).'"', $this->logged());
        $this->assertStringNotContainsString(str_repeat('d', 201), $this->logged());
    }

    public function test_body_over_16kb_is_rejected_with_413(): void
    {
        $this->report($this->legacy(['script-sample' => str_repeat('x', 17 * 1024)]))->assertStatus(413);
        $this->assertSame('', $this->logged());
    }

    public function test_invalid_json_is_rejected_with_400(): void
    {
        $this->report('not json {')->assertStatus(400);
        $this->report('"just a string"')->assertStatus(400);
        $this->report('{"unrelated": 1}')->assertStatus(400);
        $this->assertSame('', $this->logged());
    }

    public function test_it_works_without_a_csrf_token_and_sets_no_cookie(): void
    {
        $response = $this->report($this->legacy(), 'application/json');

        $response->assertNoContent();
        $this->assertEmpty($response->headers->getCookies());
    }

    public function test_it_is_throttled_to_30_per_minute(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->report($this->legacy())->assertNoContent();
        }

        $this->report($this->legacy())->assertStatus(429);
    }

    public function test_summary_counts_lines_from_a_fixture_log(): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $old = now()->subDays(30)->format('Y-m-d H:i:s');
        $line = fn (string $ts, string $dir, string $blocked, string $doc) => "[{$ts}] testing.INFO: csp-violation ".json_encode(['document' => $doc, 'directive' => $dir, 'blocked' => $blocked, 'source' => '', 'line' => 0, 'disposition' => 'report'])."\n";
        file_put_contents($this->dir.'/csp-fixture.log',
            $line($now, 'script-src-attr', 'inline', '/admin/users')
            .$line($now, 'script-src-attr', 'inline', '/admin/users')
            .$line($now, 'img-src', 'https://cdn.test', '/help')
            .$line($old, 'style-src', 'inline', '/old')
            ."[{$now}] testing.INFO: something else\n");

        Artisan::call('csp:summary', ['--days' => 7]);
        $out = Artisan::output();

        $this->assertStringContainsString('3 CSP violation(s)', $out);
        $this->assertMatchesRegularExpression('/\|\s*2\s*\|\s*script-src-attr\s*\|\s*inline\s*\|\s*\/admin\/users\s*\|/', $out);
        $this->assertMatchesRegularExpression('/\|\s*1\s*\|\s*img-src\s*\|\s*https:\/\/cdn.test\s*\|\s*\/help\s*\|/', $out);
        $this->assertStringNotContainsString('/old', $out);
    }

    public function test_summary_says_so_when_there_are_no_reports(): void
    {
        Artisan::call('csp:summary');

        $this->assertStringContainsString('No CSP violations', Artisan::output());
    }
}
