<?php

namespace NeraStatic\LaravelContent;

use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * What `config/app.yaml` says about the content: the default language and
 * the two folders. The file is optional, and so is each key.
 *
 * @internal
 */
final class AppYaml
{
    public const FILE = 'config/app.yaml';

    public const PAGES = 'pages';

    public const ASSETS = 'assets';

    private function __construct(
        /** The default language; null when the file does not name one. */
        public readonly ?string $lang,
        /** The content folder, from the repository root. */
        public readonly string $pages,
        /** The asset folder, from the repository root. */
        public readonly string $assets,
        /** Whether the file has a `content` block. */
        public readonly bool $hasBlock,
        /**
         * The entries the file does not hold: `lang`, `content.pages`, `content.assets`.
         *
         * @var list<string>
         */
        public readonly array $missing,
    ) {}

    /**
     * @throws InvalidConfiguration
     */
    public static function read(string $basePath): self
    {
        $file = $basePath.'/'.self::FILE;

        return self::parse(is_file($file) ? (string) file_get_contents($file) : '');
    }

    /**
     * @throws InvalidConfiguration
     */
    public static function parse(string $yaml): self
    {
        try {
            $data = Yaml::parse($yaml);
        } catch (ParseException $e) {
            throw InvalidConfiguration::in(self::FILE, null, 'the YAML does not parse ('.$e->getMessage().')');
        }

        $data ??= [];

        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw InvalidConfiguration::in(self::FILE, null, 'the file must hold a mapping');
        }

        $lang = $data['lang'] ?? null;

        if ($lang !== null && (! is_string($lang) || $lang === '')) {
            throw InvalidConfiguration::in(self::FILE, 'lang', 'must be a language like `en`');
        }

        $hasBlock = array_key_exists('content', $data);
        // `content:` without a value is the block with its defaults.
        $content = $data['content'] ?? [];

        if (! is_array($content) || ($content !== [] && array_is_list($content))) {
            throw InvalidConfiguration::in(self::FILE, 'content', 'must be a mapping');
        }

        $pages = self::folder($content, 'pages', self::PAGES);
        $assets = self::folder($content, 'assets', self::ASSETS);

        if (! self::apart($pages, $assets)) {
            throw InvalidConfiguration::in(self::FILE, 'content', '`pages` and `assets` must be two folders, neither inside the other');
        }

        $missing = array_values(array_filter([
            $lang === null ? 'lang' : null,
            isset($content['pages']) ? null : 'content.pages',
            isset($content['assets']) ? null : 'content.assets',
        ]));

        return new self($lang, $pages, $assets, $hasBlock, $missing);
    }

    /**
     * Whether two folders are two, neither inside the other.
     */
    public static function apart(string $pages, string $assets): bool
    {
        return $pages !== $assets && ! str_starts_with($pages, $assets.'/') && ! str_starts_with($assets, $pages.'/');
    }

    /**
     * @param  array<mixed>  $content
     */
    private static function folder(array $content, string $key, string $default): string
    {
        $folder = $content[$key] ?? $default;

        if (! is_string($folder) || ! Path::valid($folder)) {
            throw InvalidConfiguration::in(self::FILE, "content.{$key}", 'must be a folder from the repository root, like `docs/pages`');
        }

        return $folder;
    }
}
