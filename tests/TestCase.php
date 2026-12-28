<?php

namespace NeraStatic\LaravelContent\Tests;

use Illuminate\Filesystem\Filesystem;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Http\Routes;
use NeraStatic\LaravelContent\NeraContentServiceProvider;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;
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
     * Turns the live way on: `source: branch`, outside of a test as far as
     * the package can tell, with a disk of its own and the two routes.
     *
     * @param  array<string, mixed>  $config
     */
    public function live(array $config = []): void
    {
        // In a test the package reads from the repository and fetches nothing.
        $this->app['env'] = 'local';

        config([
            'nera.source' => 'branch',
            'nera.host' => 'github',
            'nera.repository' => FakeHost::REPOSITORY,
            'nera.token' => FakeHost::TOKEN,
            'nera.webhook_secret' => 'hook-secret',
            'nera.disk' => 'nera',
            'filesystems.disks.nera' => ['driver' => 'local', 'root' => $this->site().'/storage/disk'],
            'cache.default' => 'array',
            'queue.default' => 'sync',
            ...$config,
        ]);

        Routes::register($this->app->make('router'));
    }

    /**
     * Makes an empty folder the repository of the app and writes the given
     * files into it, path from the repository root => content.
     *
     * @param  array<string, string>  $files
     */
    public function site(array $files = []): string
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
