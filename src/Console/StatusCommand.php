<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\AppYaml;
use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Export\Exporter;
use NeraStatic\LaravelContent\Git;
use NeraStatic\LaravelContent\Live\Host;
use NeraStatic\LaravelContent\Live\SyncFailed;
use NeraStatic\LaravelContent\Markdown\Elements;
use NeraStatic\LaravelContent\Nera;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * @phpstan-type Status array{source: ?string, folders: ?array{pages: string, assets: string}, lang: ?string, pages: ?array<string, int>, stacks: ?array<string, int>, html: array{allowed: list<string>, ignored: list<string>}, commit: ?string, switched_at: ?string, ahead: ?int, static: array{routes: int, files: int, exported_at: ?string}, package: string, warnings: list<string>, errors: list<string>}
 */
final class StatusCommand extends Command
{
    protected $signature = 'nera:status {--json : Print the status as JSON}';

    protected $description = 'Show where the content comes from, its pages and what is wrong with it';

    public function handle(Nera $nera, Exporter $exporter): int
    {
        $status = $this->status($nera, $exporter);

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode(
                array_replace($status, [
                    'pages' => $status['pages'] === null ? null : (object) $status['pages'],
                    'stacks' => $status['stacks'] === null ? null : (object) $status['stacks'],
                ]),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
            ), $this->output::OUTPUT_RAW);
        } else {
            $this->show($status);
        }

        return $status['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return Status
     */
    private function status(Nera $nera, Exporter $exporter): array
    {
        $html = config('nera.html');
        $html = is_array($html) ? $html : false;

        $status = [
            'source' => null,
            'folders' => null,
            'lang' => null,
            'pages' => null,
            'stacks' => null,
            'html' => ['allowed' => Elements::listed($html), 'ignored' => Elements::ignored($html)],
            'commit' => null,
            'switched_at' => null,
            'ahead' => null,
            'static' => ['routes' => count($exporter->marked()), 'files' => $exporter->files(), 'exported_at' => $exporter->exportedAt()],
            'package' => Nera::version(),
            'warnings' => [],
            'errors' => [],
        ];

        if ($status['static']['routes'] > 0 && $status['static']['exported_at'] === null) {
            $status['warnings'][] = 'routes are marked with neraStatic(), but nothing is exported, so Laravel answers every page: php artisan nera:export writes them';
        }

        if ($status['static']['routes'] === 0 && $exporter->exists()) {
            $status['warnings'][] = 'public/'.Exporter::FOLDER.'/ exists, but no route is marked with neraStatic(): the web server may still deliver its pages. php artisan nera:export removes it';
        }

        try {
            $status['source'] = $nera->source();
        } catch (InvalidConfiguration $e) {
            $status['errors'][] = $e->getMessage();
        }

        $active = null;

        if ($status['source'] === 'branch' && $nera->live()) {
            $missing = $nera->missing();

            foreach ($missing as $key) {
                $status['errors'][] = "config/nera.php, key `{$key}`: is not set, so the pages come from the release";
            }

            $active = $nera->active();

            if ($active !== null) {
                $status['commit'] = $active['commit'];
                $status['switched_at'] = $active['switched_at'];
                $status['ahead'] = $this->ahead();

                if ($status['ahead'] === null) {
                    $status['warnings'][] = 'the Git host did not say by how many commits the content branch is ahead of the default branch';
                }
            } elseif ($missing === []) {
                $status['errors'][] = 'There is no active state of the content branch yet, so the pages come from the release: php artisan nera:sync fetches it.';
            }
        } else {
            $status['commit'] = Git::at(base_path())?->commit('HEAD');
        }

        try {
            $appYaml = $nera->appYaml();
        } catch (InvalidConfiguration $e) {
            $status['errors'][] = $e->getMessage();

            return $status;
        }

        $list = $nera->scan($active['commit'] ?? null);

        if ($list === null) {
            $status['errors'][] = 'config/nera.php, key `disk`: the disk does not give every file of the active state';
        }

        $status['folders'] = ['pages' => $appYaml->pages, 'assets' => $appYaml->assets];
        $status['lang'] = $nera->lang();
        $status['pages'] = $list === null ? null : $this->count($list->pages);
        $status['stacks'] = $list === null ? null : $this->count($list->stacks);
        $status['warnings'] = [...$status['warnings'], ...$this->warnings($appYaml, $status['source'], $nera->lang(), $active !== null), ...($list->warnings ?? [])];

        return $status;
    }

    /**
     * @return list<string>
     */
    private function warnings(AppYaml $appYaml, ?string $source, string $lang, bool $fetched): array
    {
        $warnings = [];

        if ($appYaml->lang === null) {
            $warnings[] = AppYaml::FILE." does not name `lang`: the package takes `{$lang}` from app.fallback_locale, Nera Pro has to guess";
        }

        // With a fetched state the folders of the release are not read.
        foreach ($fetched ? [] : [$appYaml->pages, $appYaml->assets] as $folder) {
            if (! is_dir(base_path($folder))) {
                $warnings[] = "the folder {$folder}/ is missing: php artisan nera:install creates it";
            }
        }

        if ($source === 'release' && is_dir(base_path($appYaml->assets)) && ! Assets::linked(public_path(Assets::LINK), base_path($appYaml->assets))) {
            $warnings[] = 'public/'.Assets::LINK." does not link to {$appYaml->assets}/, so images from there are not delivered: php artisan nera:install creates the link";
        }

        if ($source === 'branch' && (is_link(public_path(Assets::LINK)) || file_exists(public_path(Assets::LINK)))) {
            $warnings[] = 'public/'.Assets::LINK.' exists: the web server delivers the files of the release there, not the fetched ones. Remove it';
        }

        if (array_filter((array) config('nera.guard.authors')) === []) {
            $warnings[] = 'guard.authors is empty: nera:guard knows a commit of Nera Pro only by the line in its message';
        }

        return $warnings;
    }

    /**
     * By how many commits the content branch is ahead of the default branch.
     */
    private function ahead(): ?int
    {
        try {
            return Host::make(config('nera.host'), config('nera.repository'), config('nera.token'))->ahead((string) config('nera.branch'));
        } catch (SyncFailed) {
            return null;
        }
    }

    /**
     * How many there are per language.
     *
     * @param  list<array{locale: string, ...}>  $list
     * @return array<string, int>
     */
    private function count(array $list): array
    {
        $count = array_count_values(array_column($list, 'locale'));
        ksort($count);

        return $count;
    }

    /**
     * @param  ?array<string, int>  $count
     */
    private function perLanguage(?array $count): string
    {
        $parts = [];

        foreach ($count ?? [] as $locale => $number) {
            $parts[] = "{$locale}: {$number}";
        }

        return $count === [] ? 'none' : implode(', ', $parts);
    }

    /**
     * @param  Status  $status
     */
    private function show(array $status): void
    {
        $rows = [
            'Source' => $status['source'],
            'Content folder' => $status['folders']['pages'] ?? null,
            'Asset folder' => $status['folders']['assets'] ?? null,
            'Default language' => $status['lang'],
            'Pages' => $this->perLanguage($status['pages']),
            'Stacks' => $this->perLanguage($status['stacks']),
            'Raw HTML' => implode(', ', $status['html']['allowed']) ?: 'none',
            'Raw HTML, ignored names' => implode(', ', $status['html']['ignored']) ?: 'none',
            'Commit' => $status['commit'],
            'Package' => $status['package'],
        ];

        $static = $status['static'];
        $rows['Static export'] = $static['routes'] === 0 ? 'no route marked' : implode(', ', [
            $static['routes'] === 1 ? '1 route' : "{$static['routes']} routes",
            $static['files'] === 1 ? '1 page' : "{$static['files']} pages",
            ...($static['exported_at'] === null ? [] : [$static['exported_at']]),
        ]);

        if ($status['source'] === 'branch') {
            $rows['Switched'] = $status['switched_at'];
            $rows['Ahead of the default branch'] = $status['ahead'] === null ? null : ($status['ahead'] === 1 ? '1 commit' : "{$status['ahead']} commits");
        }

        foreach ($rows as $label => $value) {
            $this->components->twoColumnDetail($label, OutputFormatter::escape($value ?: 'unknown'));
        }

        foreach ($status['warnings'] as $warning) {
            $this->components->warn(OutputFormatter::escape($warning));
        }

        foreach ($status['errors'] as $error) {
            $this->components->error(OutputFormatter::escape($error));
        }
    }
}
