<?php

namespace NeraStatic\LaravelContent\Console;

use Illuminate\Console\Command;
use NeraStatic\LaravelContent\AppYaml;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;

final class InstallCommand extends Command
{
    protected $signature = 'nera:install {--force : Overwrite config/nera.php}';

    protected $description = 'Set up the content folder, the asset folder and the configuration of Nera content';

    public function handle(): int
    {
        try {
            $ok = $this->appYaml() && $this->folders() && $this->config();
        } catch (InvalidConfiguration $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Writes `config/app.yaml`, or adds the `content` block to the one that
     * is there and leaves the rest as it is, character for character.
     */
    private function appYaml(): bool
    {
        $file = base_path(AppYaml::FILE);
        $block = "content:\n    pages: ".AppYaml::PAGES."\n    assets: ".AppYaml::ASSETS."\n";

        if (! is_file($file)) {
            return $this->write($file, 'lang: '.config('app.locale')."\n".$block, AppYaml::FILE.' written');
        }

        $appYaml = AppYaml::read(base_path());
        $yaml = (string) file_get_contents($file);

        if ($appYaml->emptyBlock) {
            return $this->fillBlock($file, $yaml);
        }

        if ($appYaml->hasBlock) {
            return $this->skip(AppYaml::FILE.' has a content block already');
        }

        $gap = $yaml === '' || str_ends_with($yaml, "\n") ? '' : "\n";

        return $this->write($file, $yaml.$gap.$block, 'content block added to '.AppYaml::FILE);
    }

    /**
     * Writes the default folders into a `content` block that names none, so
     * the file says what applies. Every other line stays as it is.
     */
    private function fillBlock(string $file, string $yaml): bool
    {
        $filled = preg_replace_callback(
            '/^content:[ \t]*(?:~|null|\{[ \t]*\})?[ \t]*(#[^\r\n]*)?$/m',
            fn (array $line): string => 'content:'.(isset($line[1]) ? ' '.$line[1] : '')."\n    pages: ".AppYaml::PAGES."\n    assets: ".AppYaml::ASSETS,
            $yaml,
            1,
            $count,
        );

        try {
            $written = $count === 1 && is_string($filled) && ! AppYaml::parse($filled)->emptyBlock;
        } catch (InvalidConfiguration) {
            $written = false;
        }

        if (! $written || ! is_string($filled)) {
            return $this->skip('the empty content block of '.AppYaml::FILE.' is written in a way this command does not change');
        }

        return $this->write($file, $filled, 'default folders written into the content block of '.AppYaml::FILE);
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
