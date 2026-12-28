<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Live\Outcome;
use NeraStatic\LaravelContent\Live\Sync;

final class SyncCommand extends Command
{
    protected $signature = 'nera:sync {--commit= : The commit to fetch, by default the head of the content branch}';

    protected $description = 'Fetch the content branch and switch to it (source: branch)';

    public function handle(Sync $sync): int
    {
        $commit = $this->option('commit');

        try {
            $outcome = $sync->run(is_string($commit) && $commit !== '' ? $commit : null);
        } catch (InvalidConfiguration $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        match ($outcome->status) {
            Outcome::OFF => $this->components->info('Nothing fetched: the pages come from the release. The content branch is fetched with `source` set to `branch` in config/nera.php, and never in a test.'),
            Outcome::CURRENT => $this->components->info("Nothing to do: {$outcome->commit} is live already."),
            Outcome::SWITCHED => $this->components->info("{$outcome->commit} is live now."),
            default => $this->components->error('Not fetched, what was live stays live: '.$outcome->message),
        };

        return $outcome->status === Outcome::FAILED ? self::FAILURE : self::SUCCESS;
    }
}
