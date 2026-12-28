<?php

namespace NeraStatic\LaravelContent;

use NeraStatic\LaravelContent\Markdown\Frontmatter;
use Symfony\Component\Finder\Finder;

/**
 * Every page of the content folder, by the same rule as `Nera::page()`, and
 * what is wrong with the files that are none.
 *
 * @internal
 */
final class PageList
{
    private function __construct(
        /** @var list<array{name: string, locale: string}> */
        public readonly array $pages,
        /** @var list<string> */
        public readonly array $warnings,
    ) {}

    /**
     * @param  string  $folder  the content folder, from the repository root
     * @param  string  $default  the default language
     */
    public static function scan(string $basePath, string $folder, string $default): self
    {
        $root = realpath($basePath.'/'.$folder);

        if ($root === false || ! is_dir($root)) {
            return new self([], []);
        }

        $contents = [];

        foreach (Finder::create()->files()->in($root)->name('*.md')->ignoreUnreadableDirs()->sortByName() as $file) {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
            $real = $file->getRealPath();

            if (Path::valid($path) && $real !== false && str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
                $contents[$path] = (string) file_get_contents($real);
            }
        }

        return self::of($contents, $folder, $default);
    }

    /**
     * The pages among Markdown files that are given with their content,
     * path below the content folder => content.
     *
     * @param  array<string, string>  $contents
     * @param  string  $folder  the content folder, for the warnings
     * @param  string  $default  the default language
     */
    public static function of(array $contents, string $folder, string $default): self
    {
        $files = [];
        $languages = [];
        $pages = [];
        $warnings = [];

        foreach ($contents as $path => $content) {
            $path = (string) $path;
            $page = Frontmatter::read($content);
            $lang = $page['meta']['lang'] ?? $default;
            $top = str_contains($path, '/') ? explode('/', $path)[0] : null;
            $files[] = [$path, $top, $lang];

            if ($top !== null && ($top === $lang || preg_match('/^[a-z]{2}([_-][A-Z]{2})?$/', $top) === 1)) {
                $languages[$top] = true;
            }

            if ($page['error'] !== null) {
                $warnings[] = "{$folder}/{$path}: the frontmatter could not be read ({$page['error']})";
            }
        }

        foreach ($files as [$path, $top, $lang]) {
            $name = substr($path, 0, -strlen('.md'));

            if ($lang === $default) {
                $pages[] = ['name' => $name, 'locale' => $default];

                if ($top !== null && $top !== $default && isset($languages[$top])) {
                    $warnings[] = "{$folder}/{$path}: lies in the folder of a language but does not say `lang: {$top}`, so it is no page of `{$top}`";
                }
            } elseif ($top !== null && $top === $lang) {
                $pages[] = ['name' => substr($name, strlen($top) + 1), 'locale' => $top];
            } else {
                $named = is_string($lang) ? "`{$lang}`" : 'something that is no text';
                $warnings[] = "{$folder}/{$path}: its `lang` is {$named}, but it does not lie in the folder of that language, so it is never shown";
            }
        }

        return new self($pages, $warnings);
    }
}
