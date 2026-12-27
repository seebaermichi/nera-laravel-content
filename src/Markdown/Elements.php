<?php

namespace NeraStatic\LaravelContent\Markdown;

/**
 * Which elements and attributes a rendered page may hold. The tables are the
 * ones of the contract; they are closed, and a new element arrives with a
 * new version of the package, never through the configuration.
 *
 * @internal
 */
final class Elements
{
    /** The attributes every element named in `nera.html` keeps. */
    public const GLOBAL = ['class', 'title', 'lang', 'dir'];

    /** Table A, what Markdown itself writes: element => attributes. */
    public const MARKDOWN = [
        'p' => [], 'br' => [], 'hr' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'em' => [], 'strong' => [], 'code' => ['class'], 'pre' => [], 'blockquote' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['style'], 'td' => ['style'],
        'a' => ['href', 'title'], 'img' => ['src', 'alt', 'title', 'width', 'height', 'loading'],
    ];

    /** Table B, what `nera.html` can name: element => its own attributes. */
    public const LISTABLE = [
        'a' => ['href', 'target', 'rel', 'hreflang'], 'abbr' => [], 'address' => [], 'article' => [], 'aside' => [],
        'b' => [], 'bdi' => [], 'bdo' => [], 'blockquote' => [], 'br' => [], 'caption' => [], 'cite' => [], 'code' => [],
        'col' => ['span'], 'colgroup' => ['span'], 'dd' => [], 'del' => ['datetime'], 'details' => ['open'], 'dfn' => [],
        'div' => [], 'dl' => [], 'dt' => [], 'em' => [], 'figcaption' => [], 'figure' => [], 'footer' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [], 'header' => [], 'hr' => [], 'i' => [],
        'img' => ['src', 'alt', 'width', 'height', 'loading', 'srcset', 'sizes'], 'ins' => ['datetime'], 'kbd' => [],
        'li' => ['value'], 'mark' => [], 'ol' => ['start', 'reversed', 'type'], 'p' => [], 'picture' => [], 'pre' => [],
        'q' => [], 's' => [], 'samp' => [], 'section' => [], 'small' => [],
        'source' => ['srcset', 'sizes', 'media', 'type'], 'span' => [], 'strong' => [], 'sub' => [], 'summary' => [],
        'sup' => [], 'table' => [], 'tbody' => [], 'td' => ['colspan', 'rowspan'], 'tfoot' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'thead' => [], 'time' => ['datetime'], 'tr' => [], 'u' => [],
        'ul' => [], 'var' => [], 'wbr' => [],
    ];

    /** Removed with everything inside, whatever the list says. */
    public const DROPPED = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'form',
        'math', 'template', 'noscript', 'textarea', 'select', 'title', 'xmp', 'plaintext', 'noembed', 'noframes',
        'head', 'audio', 'video', 'canvas', 'frameset', 'applet',
    ];

    /**
     * The names of a `nera.html` value that count, sorted; every other name
     * is ignored.
     *
     * @param  array<mixed>|false  $html
     * @return list<string>
     */
    public static function listed(array|false $html): array
    {
        $listed = [];

        foreach ($html ?: [] as $name) {
            if (is_string($name) && isset(self::LISTABLE[$name])) {
                $listed[$name] = $name;
            }
        }

        sort($listed);

        return $listed;
    }

    /**
     * The names of a `nera.html` value that are ignored.
     *
     * @param  array<mixed>|false  $html
     * @return list<string>
     */
    public static function ignored(array|false $html): array
    {
        $ignored = [];

        foreach ($html ?: [] as $name) {
            if (! is_string($name) || ! isset(self::LISTABLE[$name])) {
                $ignored[] = is_string($name) ? $name : get_debug_type($name);
            }
        }

        return $ignored;
    }

    /**
     * Element => attributes for a list of names from `listed()`.
     *
     * @param  list<string>  $listed
     * @return array<string, list<string>>
     */
    public static function allowed(array $listed): array
    {
        $elements = self::MARKDOWN;

        foreach ($listed as $name) {
            $elements[$name] = array_values(array_unique([...$elements[$name] ?? [], ...self::LISTABLE[$name], ...self::GLOBAL]));
        }

        return $elements;
    }
}
