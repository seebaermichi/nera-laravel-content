<?php

namespace NeraStatic\LaravelContent;

use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Exceptions\PageNotFound;
use NeraStatic\LaravelContent\Live\Store;
use NeraStatic\LaravelContent\Live\SyncFailed;
use NeraStatic\LaravelContent\Markdown\Elements;
use NeraStatic\LaravelContent\Markdown\Frontmatter;
use NeraStatic\LaravelContent\Markdown\Renderer;
use NeraStatic\LaravelContent\Markdown\Tables;
use Throwable;

/**
 * The object behind the `Nera` facade.
 *
 * @phpstan-import-type Active from Store
 * @phpstan-import-type Manifest from Store
 * @phpstan-import-type Stack from Stacks
 *
 * @phpstan-type Index array{pages: list<array{name: string, locale: string}>, stacks: list<Stack>}
 */
class Nera
{
    private const PACKAGE = 'nera-static/laravel-content';

    /** Rendered pages stay in the cache for 30 days, so orphans disappear. */
    private const CACHE_SECONDS = 2_592_000;

    private ?AppYaml $appYaml = null;

    /** @var array<string, Renderer> */
    private array $renderers = [];

    private ?Store $store = null;

    /** @var array{0?: string, 1?: Manifest} a commit and its manifest, read once */
    private array $manifest = [];

    /** @var array{0?: string, 1?: Index} the key of an index and the index, built once */
    private array $index = [];

    public function __construct(private readonly Application $app) {}

    /**
     * The page of a name in a language, by default the current one.
     *
     * @throws PageNotFound
     */
    public function page(string $name, ?string $locale = null): Page
    {
        $this->source();
        $locale ??= $this->app->getLocale();

        return $this->find($name, $locale, $this->active(), false) ?? throw PageNotFound::named($name, $locale);
    }

    /**
     * The stack of a key in a language, by default the current one, or null.
     */
    public function stack(string $key, ?string $locale = null): ?Page
    {
        $this->source();
        $locale ??= $this->app->getLocale();
        $active = $this->active();
        $name = null;

        // Two with the same key: the later file wins.
        foreach ($this->index($active['commit'] ?? null)['stacks'] as $stack) {
            if ($stack['key'] === $key && $stack['locale'] === $locale) {
                $name = $stack['name'];
            }
        }

        return $name === null ? null : $this->find($name, $locale, $active, true);
    }

    /**
     * The stacks of a group in a language, by default the current one, in
     * their order. Empty when there is none.
     *
     * @return list<Page>
     */
    public function stacks(string $group, ?string $locale = null): array
    {
        $this->source();
        $locale ??= $this->app->getLocale();
        $active = $this->active();

        return array_values(array_filter(array_map(
            fn (array $stack): ?Page => $this->find($stack['name'], $locale, $active, true),
            Stacks::group($this->index($active['commit'] ?? null)['stacks'], $group, $locale),
        )));
    }

    /**
     * The page or the stack in the file of a name, or null.
     *
     * @param  ?Active  $active
     */
    private function find(string $name, string $locale, ?array $active, bool $stack): ?Page
    {
        $appYaml = $this->appYaml();

        // The folder of a language is named exactly like the locale.
        if (! Path::valid($name) || str_ends_with($name, '.md') || ! Path::valid($locale) || str_contains($locale, '/')) {
            return null;
        }

        $relative = ($locale === $this->lang() ? '' : $locale.'/').$name.'.md';
        $path = $appYaml->pages.'/'.$relative;

        if ($active !== null) {
            // The live way: the state that was fetched last, whole.
            $commit = $active['commit'];
            $content = $this->store()->read($commit, Store::PAGES, $relative);

            if ($content === null) {
                return null;
            }

            $stamp = $commit;
            $images = new Images(fn (string $asset): ?array => $this->size($commit, $asset));
        } else {
            $root = realpath($this->app->basePath($appYaml->pages));
            $file = realpath($this->app->basePath($path));

            if ($root === false || $file === false || ! is_file($file)
                || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! str_ends_with($file, '.md')) {
                return null;
            }

            $content = (string) file_get_contents($file);
            $stamp = (int) filemtime($file);
            $images = Images::local($this->app->basePath($appYaml->assets));
        }

        $page = Frontmatter::read($content);

        if ($page['error'] !== null) {
            $this->app->make('log')->warning("Nera: the frontmatter of {$path} could not be read.", ['error' => $page['error']]);
        }

        // A page belongs to the language its frontmatter names, by default
        // the default language, and exists in no other. A stack is no page.
        $lang = $page['meta']['lang'] ?? $this->lang();

        if ($lang !== $locale || Stacks::marked($page['meta']) !== $stack) {
            return null;
        }

        $listed = $this->listed();
        $key = $this->key($path, $stamp, strlen($content), $listed);

        // The images come after the cache: its key knows the page file only,
        // and an image can be added or replaced without the page changing.
        return new Page($name, $locale, $path, $page['meta'], fn (): string => $images->apply($this->render($page['body'], $listed, $key)));
    }

    /**
     * Whether a page exists in a language, by default the current one.
     */
    public function has(string $name, ?string $locale = null): bool
    {
        try {
            $this->page($name, $locale);
        } catch (PageNotFound) {
            return false;
        }

        return true;
    }

    /**
     * What `config/app.yaml` says, read from the release.
     *
     * @internal
     *
     * @throws InvalidConfiguration
     */
    public function appYaml(): AppYaml
    {
        return $this->appYaml ??= AppYaml::read($this->app->basePath());
    }

    /**
     * The default language: `lang` in `config/app.yaml`, else the fallback
     * locale of the app.
     *
     * @internal
     */
    public function lang(): string
    {
        return $this->appYaml()->lang ?? (string) $this->app->make('config')->get('app.fallback_locale');
    }

    /**
     * Where the pages come from: `release` or `branch`.
     *
     * @internal
     *
     * @throws InvalidConfiguration
     */
    public function source(): string
    {
        $source = $this->app->make('config')->get('nera.source');

        if ($source !== 'release' && $source !== 'branch') {
            throw InvalidConfiguration::in('config/nera.php', 'source', 'must be `release` or `branch`');
        }

        return $source;
    }

    /**
     * Whether the package fetches the content branch: `source: branch`,
     * outside of tests. In a test it reads from the repository and fetches
     * nothing.
     *
     * @internal
     */
    public function live(): bool
    {
        return $this->source() === 'branch' && ! $this->app->runningUnitTests();
    }

    /**
     * The keys of `config/nera.php` the live way needs and does not find.
     *
     * @internal
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $config = $this->app->make('config');

        return array_values(array_filter(
            ['host', 'repository', 'token'],
            fn (string $key): bool => ! is_string($config->get("nera.{$key}")) || trim($config->get("nera.{$key}")) === '',
        ));
    }

    /**
     * The disk with the fetched states.
     *
     * @internal
     *
     * @throws SyncFailed with `storage` when there is no such disk
     */
    public function store(): Store
    {
        if ($this->store !== null) {
            return $this->store;
        }

        try {
            return $this->store = new Store($this->app->make('filesystem')->disk($this->app->make('config')->get('nera.disk')));
        } catch (Throwable $e) {
            throw new SyncFailed('storage', 'config/nera.php, key `disk`: '.$e->getMessage());
        }
    }

    /**
     * The fetched state the pages come from, or null: then they come from
     * the release.
     *
     * @internal
     *
     * @return ?Active
     */
    public function active(): ?array
    {
        if (! $this->live() || $this->missing() !== []) {
            return null;
        }

        try {
            return $this->store()->active();
        } catch (SyncFailed) {
            return null;
        }
    }

    /**
     * Every page there is, in every language: of the fetched state in the
     * live way, else of the release.
     *
     * @internal
     *
     * @return list<array{name: string, locale: string}>
     */
    public function pages(): array
    {
        return $this->index($this->active()['commit'] ?? null)['pages'];
    }

    /**
     * Which pages and stacks there are, of a fetched state or, without a
     * commit, of the release. The files are read only when one of them
     * changed.
     *
     * @internal
     *
     * @return Index
     */
    public function index(?string $commit): array
    {
        $manifest = $commit === null ? null : $this->manifest($commit);

        if (isset($manifest['stacks'])) {
            return ['pages' => $manifest['list'], 'stacks' => $manifest['stacks']];
        }

        if ($commit !== null && $manifest === null) {
            // The disk does not answer. Nothing to remember.
            return ['pages' => [], 'stacks' => []];
        }

        $of = $commit ?? array_map(
            fn (string $file): array => [(int) @filemtime($file), (int) @filesize($file)],
            PageList::files($this->app->basePath(), $this->appYaml()->pages),
        );
        $key = 'nera:index:'.hash('sha256', (string) json_encode([$of, $this->appYaml()->pages, $this->lang(), self::version()], JSON_INVALID_UTF8_SUBSTITUTE));

        if (($this->index[0] ?? null) === $key) {
            return $this->index[1] ?? ['pages' => [], 'stacks' => []];
        }

        $cache = $this->cache();
        $index = $cache?->get($key);

        if (! is_array($index)) {
            $list = $this->scan($commit);

            // The same here: an index with a hole would stay for 30 days.
            if ($list === null) {
                return ['pages' => $manifest['list'] ?? [], 'stacks' => []];
            }

            $index = ['pages' => $list->pages, 'stacks' => $list->stacks];
            $cache?->put($key, $index, self::CACHE_SECONDS);
        }

        /** @var Index $index */
        $this->index = [$key, $index];

        return $index;
    }

    /**
     * Reads every Markdown file of a fetched state or, without a commit, of
     * the release. Null when the disk does not give all of them.
     *
     * @internal
     */
    public function scan(?string $commit): ?PageList
    {
        if ($commit === null) {
            return PageList::scan($this->app->basePath(), $this->appYaml()->pages, $this->lang());
        }

        $manifest = $this->manifest($commit);
        $contents = [];

        foreach (array_keys($manifest['pages'] ?? []) as $path) {
            $contents[(string) $path] = $this->store()->read($commit, Store::PAGES, (string) $path);
        }

        if ($manifest === null || in_array(null, $contents, true)) {
            return null;
        }

        ksort($contents, SORT_STRING);

        return PageList::of($contents, $this->appYaml()->pages, $this->lang());
    }

    /**
     * Forgets the rendered pages of a state.
     *
     * @internal
     *
     * @param  array<string, array{sha: string, size: int}>  $pages  path below the content folder => what the state holds
     */
    public function forget(string $commit, array $pages): void
    {
        $cache = $this->cache();

        foreach ($cache === null ? [] : $pages as $relative => $page) {
            $cache->forget($this->key($this->appYaml()->pages.'/'.$relative, $commit, $page['size'], $this->listed()));
        }
    }

    /**
     * The version of the package, for cache keys and reports.
     *
     * @internal
     */
    public static function version(): string
    {
        return InstalledVersions::isInstalled(self::PACKAGE)
            ? (string) InstalledVersions::getPrettyVersion(self::PACKAGE)
            : 'dev';
    }

    /**
     * @return list<string>
     */
    private function listed(): array
    {
        $html = $this->app->make('config')->get('nera.html', []);

        return Elements::listed(is_array($html) ? $html : false);
    }

    /**
     * The key of a rendered page: the file, when it changed (in the live
     * way: the commit), its size, the html list and the version.
     *
     * @param  list<string>  $listed
     */
    private function key(string $path, int|string $stamp, int $size, array $listed): string
    {
        return 'nera:page:'.hash('sha256', (string) json_encode([$path, $stamp, $size, $listed, self::version()]));
    }

    /**
     * Width and height of an asset of a fetched state, as the sync measured
     * them.
     *
     * @return ?array{0?: int, 1?: int}
     */
    private function size(string $commit, string $asset): ?array
    {
        $entry = $this->manifest($commit)['assets'][$asset] ?? null;

        return match (true) {
            ! is_array($entry) => null,
            is_int($entry['width'] ?? null) && is_int($entry['height'] ?? null) => [$entry['width'], $entry['height']],
            default => [],
        };
    }

    /**
     * What a fetched state holds, or null. A state never changes.
     *
     * @return ?Manifest
     */
    private function manifest(string $commit): ?array
    {
        if (($this->manifest[0] ?? null) !== $commit) {
            $manifest = $this->store()->manifest($commit);

            if ($manifest === null) {
                return null;
            }

            $this->manifest = [$commit, $manifest];
        }

        return $this->manifest[1] ?? null;
    }

    /**
     * @param  list<string>  $listed
     */
    private function render(string $markdown, array $listed, string $key): string
    {
        $render = fn (): string => Tables::apply(($this->renderers[implode(',', $listed)] ??= new Renderer($listed))->render($markdown));
        $cache = $this->cache();

        return $cache === null ? $render() : $cache->remember($key, self::CACHE_SECONDS, $render);
    }

    private function cache(): ?Repository
    {
        $store = $this->app->make('config')->get('nera.cache');

        return $store === false ? null : $this->app->make('cache')->store($store);
    }
}
