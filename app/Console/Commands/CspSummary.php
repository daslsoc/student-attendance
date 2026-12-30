<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Top Content-Security-Policy violations from the csp log channel (OPS-17).
 * On shared hosting nobody sees browser consoles, so this is how the owner
 * "watches for violations" before switching the policy to enforce.
 */
class CspSummary extends Command
{
    protected $signature = 'csp:summary {--days=7 : How many days back to read}';

    protected $description = 'Summarise reported CSP violations (directive, blocked source, page) with counts.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days)->startOfDay()->getTimestamp();
        $path = (string) config('logging.channels.csp.path');
        $dir = dirname($path);
        $base = pathinfo($path, PATHINFO_FILENAME);

        $files = glob($dir.'/'.$base.'*.log') ?: [];
        $counts = [];
        $total = 0;

        foreach ($files as $file) {
            $handle = fopen($file, 'r');
            if ($handle === false) {
                continue;
            }
            while (($line = fgets($handle)) !== false) {
                if (! preg_match('/^\[(\d{4}-\d{2}-\d{2} [\d:]+)\].*? csp-violation (\{.*\})/', $line, $m)) {
                    continue;
                }
                $when = strtotime($m[1]);
                $ctx = json_decode($m[2], true);
                if ($when === false || $when < $cutoff || ! is_array($ctx)) {
                    continue;
                }
                $key = ($ctx['directive'] ?? '?')."\t".($ctx['blocked'] ?? '?')."\t".($ctx['document'] ?? '?');
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                $total++;
            }
            fclose($handle);
        }

        if ($total === 0) {
            $this->info("No CSP violations reported in the last {$days} day(s).");

            return self::SUCCESS;
        }

        arsort($counts);
        $rows = [];
        foreach ($counts as $key => $count) {
            [$directive, $blocked, $document] = explode("\t", $key);
            $rows[] = [$count, $directive, $blocked, $document];
        }

        $this->info("{$total} CSP violation(s) in the last {$days} day(s):");
        $this->table(['Count', 'Directive', 'Blocked', 'Page'], array_slice($rows, 0, 50));

        return self::SUCCESS;
    }
}
