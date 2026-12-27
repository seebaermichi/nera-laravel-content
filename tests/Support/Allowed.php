<?php

namespace NeraStatic\LaravelContent\Tests\Support;

/**
 * What may be left in a rendered page, written down a second time on purpose:
 * the tests hold the contract, the package holds its own copy, and a
 * difference between the two is a failing test.
 */
final class Allowed
{
    /** The attributes every element named in `nera.html` keeps. */
    public const GLOBAL = ['class', 'title', 'lang', 'dir'];

    /** What Markdown itself writes: element => attributes. */
    public const MARKDOWN = [
        'p' => [], 'br' => [], 'hr' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'em' => [], 'strong' => [], 'code' => ['class'], 'pre' => [], 'blockquote' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['style'], 'td' => ['style'],
        'a' => ['href', 'title'], 'img' => ['src', 'alt', 'title', 'width', 'height', 'loading'],
    ];

    /** Every element `nera.html` can name: element => its own attributes. */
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

    /** Named in the concept as never allowed, whatever the list says. */
    public const NEVER = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form'];

    /** The schemes an address may have; one without a scheme is always fine. */
    public const SCHEMES = [
        'href' => ['http', 'https', 'mailto', 'tel'],
        'src' => ['http', 'https'],
        'srcset' => ['http', 'https'],
    ];

    /**
     * Element => attributes for one `nera.html` list. An empty list allows
     * what Markdown writes and nothing else.
     *
     * @param  list<string>  $html
     * @return array<string, list<string>>
     */
    public static function for(array $html): array
    {
        $elements = self::MARKDOWN;

        foreach ($html as $name) {
            if (isset(self::LISTABLE[$name])) {
                $elements[$name] = array_values(array_unique([...$elements[$name] ?? [], ...self::LISTABLE[$name], ...self::GLOBAL]));
            }
        }

        return $elements;
    }
}
