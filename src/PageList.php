<?php

namespace NeraStatic\LaravelContent;

use NeraStatic\LaravelContent\Markdown\Frontmatter;
use Symfony\Component\Finder\Finder;

/**
 * Every page and every stack of the content folder, by the same rule as
 * `Nera::page()` and `Nera::stack()`, and what is wrong with the other files.
 *
 * @internal
 *
 * @phpstan-import-type Stack from Stacks
 */
final class PageList
{
    private function __construct(
        /** @var list<array{name: string, locale: string}> */
        public readonly array $pages,
        /** @var list<Stack> sorted by their file */
        public readonly array $stacks,
        /** @var list<string> */
        public readonly array $warnings,
    ) {}

    /**
     * @param  string  $folder  the content folder, from the repository root
     * @param  string  $default  the default language
     */
    public static function scan(string $basePath, string $folder, string $default): self
    {
        return self::of(
            array_map(fn (string $file): string => (string) file_get_contents($file), self::files($basePath, $folder)),
            $folder,
            $default,
        );
    }

    /**
     * The Markdown files of the content folder, path below it => the file,
     * with links resolved. Nothing is read.
     *
     * @return array<string, string>
     */
    public static function files(string $basePath, string $folder): array
    {
        $root = realpath($basePath.'/'.$folder);

        if ($root === false || ! is_dir($root)) {
            return [];
        }

        $files = [];

        foreach (Finder::create()->files()->in($root)->name('*.md')->ignoreUnreadableDirs() as $file) {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
            $real = $file->getRealPath();

            if (Path::valid($path) && $real !== false && str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
                $files[$path] = $real;
            }
        }

        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * The pages and stacks among Markdown files that are given with their
     * content, path below the content folder => content, sorted by path.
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
        $stacks = [];
        $keys = [];
        $warnings = [];

        foreach ($contents as $path => $content) {
            $path = (string) $path;
            $page = Frontmatter::read($content);
            $lang = $page['meta']['lang'] ?? $default;
            $top = str_contains($path, '/') ? explode('/', $path)[0] : null;
            $files[] = [$path, $top, $lang, Stacks::marked($page['meta']) ? Stacks::read($page['meta']) : null];

            if ($top !== null && ($top === $lang || preg_match('/^[a-z]{2}([_-][A-Z]{2})?$/', $top) === 1)) {
                $languages[$top] = true;
            }

            if ($page['error'] !== null) {
                $warnings[] = "{$folder}/{$path}: the frontmatter could not be read ({$page['error']})";
            }
        }

        foreach ($files as [$path, $top, $lang, $stack]) {
            $name = substr($path, 0, -strlen('.md'));

            if ($lang === $default) {
                $found = ['name' => $name, 'locale' => $default];

                if ($top !== null && $top !== $default && isset($languages[$top])) {
                    $warnings[] = "{$folder}/{$path}: lies in the folder of a language but does not say `lang: {$top}`, so it is no ".($stack === null ? 'page' : 'stack')." of `{$top}`";
                }
            } elseif ($top !== null && $top === $lang) {
                $found = ['name' => substr($name, strlen($top) + 1), 'locale' => $top];
            } else {
                $named = is_string($lang) ? "`{$lang}`" : 'something that is no text';
                $warnings[] = "{$folder}/{$path}: its `lang` is {$named}, but it does not lie in the folder of that language, so it is never shown";

                continue;
            }

            if ($stack === null) {
                $pages[] = $found;

                continue;
            }

            ['key' => $key, 'group' => $group, 'order' => $order] = $stack;
            $stacks[] = $found + ['key' => $key, 'group' => $group, 'order' => $order];

            foreach ($stack['problems'] as $problem) {
                $warnings[] = "{$folder}/{$path}: {$problem}";
            }

            if ($key !== null) {
                $same = $found['locale']."\0".$key;

                if (isset($keys[$same])) {
                    $warnings[] = "{$folder}/{$path}: has the stack key `{$key}` in `{$found['locale']}` like {$folder}/{$keys[$same]}, which it replaces. A `slug` of its own keeps both";
                }

                $keys[$same] = $path;
            }
        }

        return new self($pages, $stacks, $warnings);
    }
}
