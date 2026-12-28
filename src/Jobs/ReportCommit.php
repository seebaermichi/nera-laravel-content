<?php

namespace NeraStatic\LaravelContent\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Report;
use RuntimeException;

/**
 * Tells Nera Pro after a switch which commit of the content branch is live.
 *
 * @internal
 */
final class ReportCommit implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly string $commit) {}

    public function handle(): void
    {
        $url = config('nera.report.url');
        $secret = config('nera.report.secret');

        if (! is_string($url) || $url === '' || ! is_string($secret) || $secret === '') {
            return;
        }

        $status = Report::post($url, $secret, [
            'commit' => $this->commit,
            'source' => 'branch',
            'branch' => (string) config('nera.branch'),
            // The package has no Git here that could name the tree.
            'content_tree' => null,
            'package' => Nera::version(),
        ]);

        if ($status === null || $status < 200 || $status > 299) {
            // Neither the address nor the secret belongs in a log.
            throw new RuntimeException($status === null ? 'Nera Pro could not be reached.' : "Nera Pro did not accept the report (HTTP {$status}).");
        }
    }
}
