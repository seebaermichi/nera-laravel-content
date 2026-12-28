<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\AppYaml;
use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Path;
use Symfony\Component\Yaml\Yaml;

use function Laravel\Prompts\text;

final class InstallCommand extends Command
{
    protected $signature = 'nera:install {--force : Overwrite config/nera.php}';

    protected $description = 'Set up the content folder, the asset folder and the configuration of Nera content';

    public function handle(Nera $nera): int
    {
        try {
            $ok = $this->appYaml() && $this->folders() && $this->config() && $this->link($nera);
        } catch (InvalidConfiguration $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Asks for every entry `config/app.yaml` does not hold yet and writes it
     * there, so the file says what applies. What is in the file stays as it
     * is, character for character.
     */
    private function appYaml(): bool
    {
        $file = base_path(AppYaml::FILE);
        $yaml = is_file($file) ? (string) file_get_contents($file) : '';
        $current = AppYaml::parse($yaml);

        if ($current->missing === []) {
            return $this->skip(AppYaml::FILE.' is complete');
        }

        $lang = $current->lang ?? text(
            label: 'What is the default language of the content?',
            default: (string) config('app.locale'),
            required: true,
            validate: fn (string $value): ?string => Path::valid($value) && ! str_contains($value, '/')
                ? null
                : 'A language is a locale of the app, like `en` or `de_AT`.',
            hint: 'Pages of this language lie directly in the content folder, every other language in a folder of its name.',
        );

        $pages = in_array('content.pages', $current->missing, true)
            ? $this->folder('Where do the pages live?', AppYaml::PAGES, $current->hasBlock ? $current->assets : null)
            : $current->pages;

        $assets = in_array('content.assets', $current->missing, true)
            ? $this->folder('Where do images and documents live?', AppYaml::ASSETS, $pages)
            : $current->assets;

        $filled = $this->fill($yaml, $current, ['lang' => $lang, 'pages' => $pages, 'assets' => $assets]);

        if ($filled === null) {
            return $this->failed(AppYaml::FILE." could not be completed without touching your lines. Add to it by hand:\n\n"
                .$this->fill('', AppYaml::parse(''), ['lang' => $lang, 'pages' => $pages, 'assets' => $assets]));
        }

        return $this->write($file, $filled, AppYaml::FILE.($yaml === '' ? ' written' : ' completed'));
    }

    /**
     * Asks for a folder that is valid and apart from the other one.
     */
    private function folder(string $label, string $default, ?string $other): string
    {
        return text(
            label: $label,
            default: $default,
            required: true,
            validate: fn (string $value): ?string => match (true) {
                ! Path::valid($value) => 'A folder from the repository root, like `pages` or `docs/pages`.',
                $other !== null && ! AppYaml::apart($value, $other) => "The folder must lie apart from `{$other}`.",
                default => null,
            },
            hint: 'A folder from the repository root.',
        );
    }

    /**
     * The file with its missing entries added, or null when that is not
     * possible without rewriting lines that are there.
     *
     * @param  array{lang: string, pages: string, assets: string}  $values
     */
    private function fill(string $yaml, AppYaml $current, array $values): ?string
    {
        $end = $yaml === '' || str_ends_with($yaml, "\n") ? '' : "\n";
        $line = fn (string $key, string $indent = ''): string => $indent.$key.': '.Yaml::dump($values[$key])."\n";
        $missing = array_values(array_intersect(['pages', 'assets'], array_map(fn (string $key): string => substr($key, 8), $current->missing)));

        if ($current->lang === null) {
            $yaml .= $end.$line('lang');
            $end = '';
        }

        if (! $current->hasBlock) {
            $yaml .= $end."content:\n".$line('pages', '    ').$line('assets', '    ');
        } elseif (count($missing) === 2) {
            // `content:`, `content: {}` or `content: ~`, with or without a comment.
            $yaml = preg_replace_callback(
                '/^content:[ \t]*(?:~|null|\{[ \t]*\})?[ \t]*(#[^\r\n]*)?$/m',
                fn (array $match): string => 'content:'.(isset($match[1]) ? ' '.$match[1] : '')."\n".$line('pages', '    ').rtrim($line('assets', '    ')),
                $yaml,
                1,
            );
        } elseif (count($missing) === 1) {
            // Below the `content:` line, indented like the entry that is there.
            $yaml = preg_replace_callback(
                '/^(content:[ \t]*(?:#[^\r\n]*)?\r?\n)(?=(?:[ \t]*(?:#[^\r\n]*)?\r?\n)*([ \t]+)[^\s#])/m',
                fn (array $match): string => $match[1].$line($missing[0], $match[2]),
                $yaml,
                1,
            );
        }

        try {
            $filled = AppYaml::parse((string) $yaml);
        } catch (InvalidConfiguration) {
            return null;
        }

        return [$filled->missing, $filled->lang, $filled->pages, $filled->assets] === [[], $values['lang'], $values['pages'], $values['assets']]
            ? (string) $yaml
            : null;
    }

    private function folders(): bool
    {
        $appYaml = AppYaml::read(base_path());

        foreach ([$appYaml->pages, $appYaml->assets] as $folder) {
            if (is_dir(base_path($folder))) {
                $this->skip("{$folder}/ exists already");
            } elseif (@mkdir(base_path($folder), 0755, true)) {
                $this->components->info("{$folder}/ created");
            } else {
                return $this->failed("{$folder}/ could not be created");
            }

            // Git takes no empty folder along, and without the asset folder
            // the link in public/ leads nowhere after a deploy.
            if (count((array) scandir(base_path($folder))) === 2 && @file_put_contents(base_path($folder.'/.gitkeep'), '') === false) {
                return $this->failed("{$folder}/.gitkeep could not be written");
            }
        }

        return true;
    }

    private function config(): bool
    {
        $file = config_path('nera.php');

        if (is_file($file) && ! $this->option('force')) {
            return $this->skip('config/nera.php exists already (--force overwrites it)');
        }

        return $this->write($file, (string) file_get_contents(__DIR__.'/../../config/nera.php'), 'config/nera.php published');
    }

    /**
     * The link over which the web server delivers the asset folder. The live
     * way has none: there the package delivers the files itself.
     */
    private function link(Nera $nera): bool
    {
        if ($nera->source() !== 'release') {
            return true;
        }

        $link = public_path(Assets::LINK);
        $folder = AppYaml::read(base_path())->assets;

        if (Assets::linked($link, base_path($folder))) {
            return $this->skip('public/'.Assets::LINK." links to {$folder}/ already");
        }

        if (is_link($link) || file_exists($link)) {
            return $this->failed('public/'.Assets::LINK." exists and is not the link to {$folder}/. Remove it and run the command again.");
        }

        if (! is_dir(dirname($link))) {
            @mkdir(dirname($link), 0755, true);
        }

        if (! Assets::link($link, base_path($folder))) {
            return $this->failed('public/'.Assets::LINK.' could not be created');
        }

        $this->components->info('public/'.Assets::LINK." links to {$folder}/ now. Commit the link, so every deploy has it.");

        return true;
    }

    private function write(string $file, string $content, string $done): bool
    {
        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        if (@file_put_contents($file, $content) === false) {
            return $this->failed("{$file} could not be written");
        }

        $this->components->info($done);

        return true;
    }

    private function skip(string $why): bool
    {
        $this->components->twoColumnDetail($why, '<fg=gray>unchanged</>');

        return true;
    }

    private function failed(string $why): bool
    {
        $this->components->error($why);

        return false;
    }
}
