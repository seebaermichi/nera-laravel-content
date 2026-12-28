<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Git;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Report;

final class ReportCommand extends Command
{
    protected $signature = 'nera:report {commit? : The commit that is live now, by default the one of the release}';

    protected $description = 'Tell Nera Pro which commit is live';

    public function handle(Nera $nera): int
    {
        $url = config('nera.report.url');
        $secret = config('nera.report.secret');

        if (! is_string($url) || $url === '') {
            $this->components->info('Nothing reported: report.url is not set in config/nera.php.');

            return self::SUCCESS;
        }

        if (! is_string($secret) || $secret === '') {
            return $this->failed('report.secret is not set in config/nera.php, and Nera Pro accepts signed reports only.');
        }

        try {
            $body = $this->body($nera);
        } catch (InvalidConfiguration $e) {
            return $this->failed($e->getMessage());
        }

        if ($body === null) {
            return $this->failed('No commit is known. Name it: php artisan nera:report <commit>');
        }

        $status = Report::post($url, $secret, $body);

        if ($status === null) {
            return $this->failed('Nera Pro could not be reached.');
        }

        if ($status < 200 || $status > 299) {
            return $this->failed("Nera Pro did not accept the report (HTTP {$status}).");
        }

        $this->components->info("Reported to Nera Pro: {$body['commit']} is live.");

        return self::SUCCESS;
    }

    /**
     * @return ?array{commit: string, source: string, branch: ?string, content_tree: ?string, package: string}
     */
    private function body(Nera $nera): ?array
    {
        $release = $nera->source() === 'release';
        $git = Git::at(base_path());
        $given = $this->argument('commit');

        // In the live way the fetched state is live, not the release.
        $commit = match (true) {
            is_string($given) && preg_match('/^[0-9a-f]{40}$/iD', $given) === 1 => strtolower($given),
            is_string($given) => $git?->commit($given),
            $release => $git?->commit('HEAD'),
            default => $nera->active()['commit'] ?? null,
        };

        if ($commit === null) {
            return null;
        }

        return [
            'commit' => $commit,
            'source' => $nera->source(),
            'branch' => $release ? null : (string) config('nera.branch'),
            'content_tree' => $release ? $git?->tree($commit, $nera->appYaml()->pages) : null,
            'package' => Nera::version(),
        ];
    }

    private function failed(string $why): int
    {
        $this->components->error($why);

        return self::FAILURE;
    }
}
