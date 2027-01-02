<?php

namespace NeraStatic\LaravelContent;

use Closure;

/**
 * The step after the renderer: an image from the asset folder gets the
 * address the web server knows, its size and `loading="lazy"`. Every other
 * image stays as it is.
 *
 * @internal
 */
final class Images
{
    /**
     * @param  Closure(string): ?array{0?: int, 1?: int}  $lookup  a path below the asset folder in; out: null when no
     *                                                             file of an allowed type lies there, else its width and height, or nothing when they are not known
     */
    public function __construct(private readonly Closure $lookup) {}

    /**
     * The images of an asset folder in the release.
     *
     * @param  string  $folder  the asset folder, as an absolute path
     */
    public static function local(string $folder): self
    {
        return new self(function (string $path) use ($folder): ?array {
            $file = self::file($folder, $path);

            return $file === null ? null : (self::measure($file) ?? []);
        });
    }

    /**
     * The file of a path below a folder, or null: missing, behind a link
     * that leaves the folder, of a type that is not allowed, or not what its
     * name says.
     */
    public static function file(string $folder, string $path): ?string
    {
        $root = realpath($folder);
        $file = realpath($folder.'/'.$path);

        return Path::valid($path) && $root !== false && $file !== false && is_file($file)
            && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && Assets::allowed($path) && Assets::allowed($file) && Assets::genuineFile($file) ? $file : null;
    }

    /**
     * Width and height of an image file as browsers show it, or null.
     *
     * @return ?array{int, int}
     */
    public static function measure(string $file): ?array
    {
        $size = @getimagesize($file);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return self::turned($file, $size[2]) ? [$size[1], $size[0]] : [$size[0], $size[1]];
    }

    /**
     * HTML from the renderer in: every `<`, `>` and `"` of a text or a value
     * is escaped there, so a tag ends at the first `>`.
     */
    public function apply(string $html): string
    {
        return (string) preg_replace_callback('/<img((?:\s+[a-z]+="[^"]*")*)(\s*\/?>)/', function (array $tag): string {
            preg_match_all('/\s+([a-z]+)="([^"]*)"/', $tag[1], $found);
            $attributes = array_combine($found[1], $found[2]);
            $src = html_entity_decode($attributes['src'] ?? '', ENT_QUOTES | ENT_HTML5);
            $size = $this->find($src);
            $prefix = '/'.Assets::LINK;

            // An address that is complete already, as Nera Pro copies it.
            if ($size === null && str_starts_with($src, $prefix.'/')) {
                $size = $this->find(substr($src, strlen($prefix)));
                $prefix = '';
            }

            if ($size === null) {
                return $tag[0];
            }

            $attributes['src'] = $prefix.$attributes['src'];
            $attributes += $this->size($size, $attributes);
            $attributes += ['loading' => 'lazy'];

            $html = '<img';

            foreach ($attributes as $name => $value) {
                $html .= ' '.$name.'="'.$value.'"';
            }

            return $html.$tag[2];
        }, $html);
    }

    /**
     * The size of the file an address means, or null when it is none of the
     * asset folder.
     *
     * @return ?array{0?: int, 1?: int}
     */
    private function find(string $src): ?array
    {
        $path = rawurldecode((string) preg_replace('/[?#].*$/s', '', $src));

        if (! str_starts_with($path, '/') || ! Path::valid(substr($path, 1)) || ! Assets::allowed($path)) {
            return null;
        }

        return ($this->lookup)(substr($path, 1));
    }

    /**
     * What is missing of `width` and `height`. With one of the two there, the
     * other one follows from the proportions of the file.
     *
     * @param  array{0?: int, 1?: int}  $size
     * @param  array<string, string>  $attributes
     * @return array<string, string>
     */
    private function size(array $size, array $attributes): array
    {
        if (! isset($size[0], $size[1]) || $size[0] < 1 || $size[1] < 1) {
            return [];
        }

        [$width, $height] = $size;
        $givenWidth = $attributes['width'] ?? null;
        $givenHeight = $attributes['height'] ?? null;

        if ($givenWidth === null && $givenHeight === null) {
            return ['width' => (string) $width, 'height' => (string) $height];
        }

        if ($givenHeight === null && ctype_digit((string) $givenWidth)) {
            return ['height' => (string) (int) round((int) $givenWidth * $height / $width)];
        }

        if ($givenWidth === null && ctype_digit((string) $givenHeight)) {
            return ['width' => (string) (int) round((int) $givenHeight * $width / $height)];
        }

        return [];
    }

    /**
     * Whether browsers show the file on its side, as its EXIF data says.
     */
    private static function turned(string $file, int $type): bool
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return false;
        }

        $exif = @exif_read_data($file);

        return is_array($exif) && in_array($exif['Orientation'] ?? null, [5, 6, 7, 8], true);
    }
}
