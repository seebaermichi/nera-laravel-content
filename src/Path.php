<?php

namespace NeraStatic\LaravelContent;

/**
 * The one rule for a path below the repository root, a folder or a page name:
 * segments divided by `/`, none of them empty, `.`, `..` or starting with a
 * dot, and no backslash, null byte or control character anywhere.
 *
 * @internal
 */
final class Path
{
    public static function valid(string $path): bool
    {
        if ($path === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $path) === 1) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment[0] === '.') {
                return false;
            }
        }

        return true;
    }

    /**
     * The path below a folder, or null when it does not lie there or breaks
     * the rule.
     */
    public static function below(string $folder, string $path): ?string
    {
        if (! str_starts_with($path, $folder.'/')) {
            return null;
        }

        $rest = substr($path, strlen($folder) + 1);

        return self::valid($rest) ? $rest : null;
    }
}
