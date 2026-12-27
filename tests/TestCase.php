<?php

namespace NeraStatic\LaravelContent\Tests;

use Illuminate\Filesystem\Filesystem;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\NeraContentServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    private ?string $site = null;

    protected function tearDown(): void
    {
        if ($this->site !== null) {
            (new Filesystem)->deleteDirectory($this->site);
            $this->site = null;
        }

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [NeraContentServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Nera' => Nera::class];
    }

    /**
     * Makes an empty folder the repository of the app and writes the given
     * files into it, path from the repository root => content.
     *
     * @param  array<string, string>  $files
     */
    protected function site(array $files = []): string
    {
        if ($this->site === null) {
            $this->site = (string) realpath(sys_get_temp_dir()).'/nera-'.bin2hex(random_bytes(6));
            mkdir($this->site, 0755, true);
            $this->app->setBasePath($this->site);
        }

        foreach ($files as $path => $content) {
            $file = $this->site.'/'.$path;

            if (! is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }

            file_put_contents($file, $content);
        }

        return $this->site;
    }
}
