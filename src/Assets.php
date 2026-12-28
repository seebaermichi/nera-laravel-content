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

    /** How many bytes of a file say what it is: the `ftyp` box of an AVIF is the longest start. */
    public const HEAD = 64;

    /**
     * A part of a file name, between two dots, that makes a web server run
     * the file: an Apache with `AddHandler` runs `team.php.jpg`. Nera Pro has
     * the same pattern.
     */
    private const RUN_BY_A_WEB_SERVER = '/^(php\d*|phtml|phar|pht|cgi|pl|py|rb|sh|asp|aspx|jsp|shtml)$/i';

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

    /**
     * Whether the name is one the asset folder may hold: its last extension
     * is an allowed one, whatever its case, and no other part of the name is
     * an extension a web server runs. The first part is the name, never an
     * extension, so `php.jpg` is a picture.
     */
    public static function allowed(string $path): bool
    {
        $parts = explode('.', basename($path));
        $extension = strtolower((string) array_pop($parts));

        return $parts !== [] && $parts[0] !== ''
            && in_array($extension, self::EXTENSIONS, true)
            && preg_grep(self::RUN_BY_A_WEB_SERVER, array_slice($parts, 1)) === [];
    }

    /**
     * Whether a file starts the way its extension says, so a script named
     * `x.jpg` is no asset. It stops a renamed file, not a picture that also
     * carries code: that is what the rule on the name is for.
     *
     * @param  string  $path  the file, for its last extension
     * @param  string  $head  the file, or at least its first {@see self::HEAD} bytes
     */
    public static function genuine(string $path, string $head): bool
    {
        $head = substr($head, 0, self::HEAD);

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'gif' => str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a'),
            'webp' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP',
            'avif' => self::avif($head),
            'pdf' => str_starts_with($head, '%PDF-'),
            default => false,
        };
    }

    /**
     * Whether a file on disk starts the way its extension says.
     */
    public static function genuineFile(string $file): bool
    {
        $head = @file_get_contents($file, false, null, 0, self::HEAD);

        return is_string($head) && self::genuine($file, $head);
    }

    /**
     * An ISO media file whose `ftyp` box names the brand `avif` or `avis`,
     * as the major brand or among the compatible ones.
     */
    private static function avif(string $head): bool
    {
        if (strlen($head) < 12 || substr($head, 4, 4) !== 'ftyp') {
            return false;
        }

        /** @var array{1: int} $size */
        $size = unpack('N', $head);
        $box = substr($head, 0, min(max($size[1], 16), self::HEAD));

        // The major brand, four bytes of version, then the compatible brands, four bytes each.
        return array_intersect(['avif', 'avis'], [substr($box, 8, 4), ...str_split(substr($box, 16), 4)]) !== [];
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
