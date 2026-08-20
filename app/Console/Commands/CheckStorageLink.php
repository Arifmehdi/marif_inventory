<?php

namespace App\Console\Commands;

use App\Support\SystemDiagnostics;
use Illuminate\Console\Command;

/**
 * Diagnoses why uploaded images do not appear.
 *
 * The checks themselves live in SystemDiagnostics, which the System panel in
 * settings also renders — a server without a usable terminal still needs to
 * be able to answer this question.
 */
class CheckStorageLink extends Command
{
    protected $signature = 'storage:check {--all : Include the environment checks as well}';

    protected $description = 'Diagnose why uploaded images are not being served';

    public function handle(SystemDiagnostics $diagnostics): int
    {
        $checks = $diagnostics->storage();

        if ($this->option('all')) {
            $checks = array_merge($checks, $diagnostics->environment());
        }

        $this->newLine();
        $this->line('<options=bold>System diagnostics</>');
        $this->newLine();

        $failures = 0;

        foreach ($checks as $check) {
            [$tag, $colour] = match ($check['status']) {
                'ok' => ['PASS', 'green'],
                'warning' => ['WARN', 'yellow'],
                'fail' => ['FAIL', 'red'],
                default => ['INFO', 'gray'],
            };

            if ($check['status'] === 'fail') {
                $failures++;
            }

            $this->line(sprintf(
                '  <fg=%s>%s</>  %-26s %s',
                $colour,
                $tag,
                $check['label'],
                $check['detail'],
            ));

            if ($check['fix'] !== null) {
                $this->line('        <fg=yellow>'.$check['fix'].'</>');
            }
        }

        $this->newLine();

        if ($failures === 0) {
            $this->info('No problems found.');
            $this->line('  If images still fail, the web server is refusing the request before it reaches the application.');
            $this->line('  Check the rewrite rules for a blocked /storage path, and that Apache may follow symlinks.');

            return self::SUCCESS;
        }

        $this->error("{$failures} problem(s) found. Each is listed above with what to do about it.");

        return self::FAILURE;
    }
}
