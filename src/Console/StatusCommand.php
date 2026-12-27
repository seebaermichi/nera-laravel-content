<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\AppYaml;
use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Git;
use NeraStatic\LaravelContent\Markdown\Elements;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\PageList;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * @phpstan-type Status array{source: ?string, folders: ?array{pages: string, assets: string}, lang: ?string, pages: ?array<string, int>, html: array{allowed: list<string>, ignored: list<string>}, commit: ?string, package: string, warnings: list<string>, errors: list<string>}
 */
final class StatusCommand extends Command
{
    protected $signature = 'nera:status {--json : Print the status as JSON}';

    protected $description = 'Show where the content comes from, its pages and what is wrong with it';

    public function handle(Nera $nera): int
    {
        $status = $this->status($nera);

        if ($this->option('json')) {
            $this->output->writeln((string) json_encode(
                array_replace($status, ['pages' => $status['pages'] === null ? null : (object) $status['pages']]),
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
    private function status(Nera $nera): array
    {
        $html = config('nera.html');
        $html = is_array($html) ? $html : false;

        $status = [
            'source' => null,
            'folders' => null,
            'lang' => null,
            'pages' => null,
            'html' => ['allowed' => Elements::listed($html), 'ignored' => Elements::ignored($html)],
            'commit' => null,
            'package' => Nera::version(),
            'warnings' => [],
            'errors' => [],
        ];

        try {
            $status['source'] = $nera->source();
        } catch (InvalidConfiguration $e) {
            $status['errors'][] = $e->getMessage();
        }

        if ($status['source'] === 'branch') {
            $status['errors'][] = 'There is no active state of the content branch: this version cannot fetch it yet. The pages come from the release.';
        } else {
            $status['commit'] = Git::at(base_path())?->commit('HEAD');
        }

        try {
            $appYaml = $nera->appYaml();
        } catch (InvalidConfiguration $e) {
            $status['errors'][] = $e->getMessage();

            return $status;
        }

        $list = PageList::scan(base_path(), $appYaml->pages, $nera->lang());
        $pages = array_count_values(array_column($list->pages, 'locale'));
        ksort($pages);

        $status['folders'] = ['pages' => $appYaml->pages, 'assets' => $appYaml->assets];
        $status['lang'] = $nera->lang();
        $status['pages'] = $pages;
        $status['warnings'] = [...$this->warnings($appYaml, $status['source'], $nera->lang()), ...$list->warnings];

        return $status;
    }

    /**
     * @return list<string>
     */
    private function warnings(AppYaml $appYaml, ?string $source, string $lang): array
    {
        $warnings = [];

        if ($appYaml->lang === null) {
            $warnings[] = AppYaml::FILE." does not name `lang`: the package takes `{$lang}` from app.fallback_locale, Nera Pro has to guess";
        }

        foreach ([$appYaml->pages, $appYaml->assets] as $folder) {
            if (! is_dir(base_path($folder))) {
                $warnings[] = "the folder {$folder}/ is missing: php artisan nera:install creates it";
            }
        }

        if ($source === 'release' && is_dir(base_path($appYaml->assets)) && ! Assets::linked(public_path(Assets::LINK), base_path($appYaml->assets))) {
            $warnings[] = 'public/'.Assets::LINK." does not link to {$appYaml->assets}/, so images from there are not delivered: php artisan nera:install creates the link";
        }

        if (array_filter((array) config('nera.guard.authors')) === []) {
            $warnings[] = 'guard.authors is empty: nera:guard knows a commit of Nera Pro only by the line in its message';
        }

        return $warnings;
    }

    /**
     * @param  Status  $status
     */
    private function show(array $status): void
    {
        $pages = [];

        foreach ($status['pages'] ?? [] as $locale => $count) {
            $pages[] = "{$locale}: {$count}";
        }

        $rows = [
            'Source' => $status['source'],
            'Content folder' => $status['folders']['pages'] ?? null,
            'Asset folder' => $status['folders']['assets'] ?? null,
            'Default language' => $status['lang'],
            'Pages' => $status['pages'] === [] ? 'none' : implode(', ', $pages),
            'Raw HTML' => implode(', ', $status['html']['allowed']) ?: 'none',
            'Raw HTML, ignored names' => implode(', ', $status['html']['ignored']) ?: 'none',
            'Commit' => $status['commit'],
            'Package' => $status['package'],
        ];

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
