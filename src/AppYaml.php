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
        /** Whether that block names no folder at all (`content:`, `content: {}`). */
        public readonly bool $emptyBlock,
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

        if ($pages === $assets || str_starts_with($pages, $assets.'/') || str_starts_with($assets, $pages.'/')) {
            throw InvalidConfiguration::in(self::FILE, 'content', '`pages` and `assets` must be two folders, neither inside the other');
        }

        return new self($lang, $pages, $assets, $hasBlock, $hasBlock && $content === []);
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
