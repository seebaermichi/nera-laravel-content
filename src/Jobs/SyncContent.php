<?php

namespace NeraStatic\LaravelContent\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use NeraStatic\LaravelContent\Live\Sync;

/**
 * Fetches a commit of the content branch and switches to it. Queued by the
 * webhook.
 *
 * @internal
 */
final class SyncContent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** A sync that failed is not tried again: `nera:sync` on a schedule is. */
    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly string $commit) {}

    public function handle(Sync $sync): void
    {
        $sync->run($this->commit);
    }
}
