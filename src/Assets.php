<?php

namespace NeraStatic\LaravelContent;

/**
 * The asset folder: which files it may hold, and the link in `public/` over
 * which the web server delivers them.
 */
final class Assets
{
    /** The allowed file types, by their last extension. Nera Pro has the same list. */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf'];

    /** What each allowed type is delivered as. */
    public const TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'pdf' => 'application/pdf',
    ];

    /** The name of the link in `public/`, and the first segment of every address. */
    public const LINK = 'nera-assets';

    public static function allowed(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * Whether the link leads to the asset folder.
     *
     * @internal
     */
    public static function linked(string $link, string $folder): bool
    {
        return is_link($link) && realpath($link) !== false && realpath($link) === realpath($folder);
    }

    /**
     * Links the folder with a relative target, so the link can be committed
     * and holds in every release, wherever that lies.
     *
     * @internal
     */
    public static function link(string $link, string $folder): bool
    {
        $from = realpath(dirname($link));
        $to = realpath($folder);

        if ($from === false || $to === false) {
            return false;
        }

        $from = explode(DIRECTORY_SEPARATOR, $from);
        $to = explode(DIRECTORY_SEPARATOR, $to);

        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return @symlink(implode('/', [...array_fill(0, count($from), '..'), ...$to]), $link);
    }
}
