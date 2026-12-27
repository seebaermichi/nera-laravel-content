<?php

namespace NeraStatic\LaravelContent;

/**
 * The step after the renderer: an image from the asset folder gets the
 * address the web server knows, its size and `loading="lazy"`. Every other
 * image stays as it is.
 *
 * @internal
 */
final class Images
{
    public function __construct(
        /** The asset folder, as an absolute path. */
        private readonly string $folder,
    ) {}

    /**
     * HTML from the renderer in: every `<`, `>` and `"` of a text or a value
     * is escaped there, so a tag ends at the first `>`.
     */
    public function apply(string $html): string
    {
        return (string) preg_replace_callback('/<img((?:\s+[a-z]+="[^"]*")*)(\s*\/?>)/', function (array $tag): string {
            preg_match_all('/\s+([a-z]+)="([^"]*)"/', $tag[1], $found);
            $attributes = array_combine($found[1], $found[2]);
            $file = $this->file(html_entity_decode($attributes['src'] ?? '', ENT_QUOTES | ENT_HTML5));

            if ($file === null) {
                return $tag[0];
            }

            $attributes['src'] = '/'.Assets::LINK.$attributes['src'];
            $attributes += $this->size($file, $attributes);
            $attributes += ['loading' => 'lazy'];

            $html = '<img';

            foreach ($attributes as $name => $value) {
                $html .= ' '.$name.'="'.$value.'"';
            }

            return $html.$tag[2];
        }, $html);
    }

    /**
     * The file an address means, or null when it is none of the asset folder.
     */
    private function file(string $src): ?string
    {
        $path = rawurldecode((string) preg_replace('/[?#].*$/s', '', $src));

        if (! str_starts_with($path, '/') || ! Path::valid(substr($path, 1)) || ! Assets::allowed($path)) {
            return null;
        }

        $root = realpath($this->folder);
        $file = realpath($this->folder.$path);

        return $root !== false && $file !== false && is_file($file)
            && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && Assets::allowed($file) ? $file : null;
    }

    /**
     * What is missing of `width` and `height`. With one of the two there, the
     * other one follows from the proportions of the file.
     *
     * @param  array<string, string>  $attributes
     * @return array<string, string>
     */
    private function size(string $file, array $attributes): array
    {
        $size = @getimagesize($file);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            return [];
        }

        [$width, $height] = $this->turned($file, $size[2]) ? [$size[1], $size[0]] : [$size[0], $size[1]];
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
    private function turned(string $file, int $type): bool
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return false;
        }

        $exif = @exif_read_data($file);

        return is_array($exif) && in_array($exif['Orientation'] ?? null, [5, 6, 7, 8], true);
    }
}
