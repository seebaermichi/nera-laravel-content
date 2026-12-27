<?php

namespace NeraStatic\LaravelContent;

use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Exceptions\PageNotFound;
use NeraStatic\LaravelContent\Markdown\Elements;
use NeraStatic\LaravelContent\Markdown\Frontmatter;
use NeraStatic\LaravelContent\Markdown\Renderer;

/**
 * The object behind the `Nera` facade.
 */
class Nera
{
    private const PACKAGE = 'nera-static/laravel-content';

    /** Rendered pages stay in the cache for 30 days, so orphans disappear. */
    private const CACHE_SECONDS = 2_592_000;

    private ?AppYaml $appYaml = null;

    /** @var array<string, Renderer> */
    private array $renderers = [];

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
        $appYaml = $this->appYaml();

        // The folder of a language is named exactly like the locale.
        if (! Path::valid($name) || str_ends_with($name, '.md') || ! Path::valid($locale) || str_contains($locale, '/')) {
            throw PageNotFound::named($name, $locale);
        }

        $path = $appYaml->pages.'/'.($locale === $this->lang() ? '' : $locale.'/').$name.'.md';
        $root = realpath($this->app->basePath($appYaml->pages));
        $file = realpath($this->app->basePath($path));

        if ($root === false || $file === false || ! is_file($file)
            || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! str_ends_with($file, '.md')) {
            throw PageNotFound::named($name, $locale);
        }

        $page = Frontmatter::read((string) file_get_contents($file));

        if ($page['error'] !== null) {
            $this->app->make('log')->warning("Nera: the frontmatter of {$path} could not be read.", ['error' => $page['error']]);
        }

        // A page belongs to the language its frontmatter names, by default
        // the default language, and exists in no other.
        $lang = $page['meta']['lang'] ?? $this->lang();

        if ($lang !== $locale) {
            throw PageNotFound::named($name, $locale);
        }

        $html = $this->app->make('config')->get('nera.html', []);
        $listed = Elements::listed(is_array($html) ? $html : false);
        $key = [$path, filemtime($file), filesize($file), $listed, self::version()];

        // The images come after the cache: its key knows the page file only,
        // and an image can be added or replaced without the page changing.
        $images = new Images($this->app->basePath($appYaml->assets));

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
     * @param  list<string>  $listed
     * @param  array<mixed>  $key
     */
    private function render(string $markdown, array $listed, array $key): string
    {
        $render = fn (): string => ($this->renderers[implode(',', $listed)] ??= new Renderer($listed))->render($markdown);
        $cache = $this->cache();

        return $cache === null
            ? $render()
            : $cache->remember('nera:page:'.hash('sha256', (string) json_encode($key)), self::CACHE_SECONDS, $render);
    }

    private function cache(): ?Repository
    {
        $store = $this->app->make('config')->get('nera.cache');

        return $store === false ? null : $this->app->make('cache')->store($store);
    }
}
