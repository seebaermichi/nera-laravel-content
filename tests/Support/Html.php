<?php

namespace NeraStatic\LaravelContent\Tests\Support;

use Dom\HTMLDocument;
use Masterminds\HTML5;

/**
 * Reads rendered HTML the way a browser does, so a test judges the elements
 * and attributes that exist after parsing, never the text of the markup.
 *
 * PHP 8.4 and later parse with the native HTML5 parser. Before that there is
 * none, so the tests use `masterminds/html5`, which `symfony/html-sanitizer`
 * 7 brings along.
 */
final class Html
{
    private const XHTML = 'http://www.w3.org/1999/xhtml';

    /**
     * Everything in $html that $allowed (element => attributes) does not
     * cover, in words; empty when the HTML is clean.
     *
     * @param  array<string, list<string>>  $allowed
     * @return list<string>
     */
    public static function findings(string $html, array $allowed): array
    {
        $findings = [];

        foreach (self::elements($html) as $element) {
            $name = strtolower((string) $element->localName);

            if ($element->namespaceURI !== self::XHTML) {
                $findings[] = "foreign element <{$name}>";

                continue;
            }

            if (! array_key_exists($name, $allowed)) {
                $findings[] = "element <{$name}>";

                continue;
            }

            foreach ($element->attributes as $attribute) {
                $key = strtolower($attribute->name);
                $value = (string) $attribute->value;

                if (! in_array($key, $allowed[$name], true)) {
                    $findings[] = "attribute {$key} on <{$name}>";
                } elseif ($key === 'style' && preg_match('/^text-align:(left|center|right)$/', $value) !== 1) {
                    $findings[] = "style \"{$value}\" on <{$name}>";
                } elseif (isset(Allowed::SCHEMES[$key]) && ! self::addressesAllowed($key, $value)) {
                    $findings[] = "address {$key}=\"{$value}\" on <{$name}>";
                }
            }
        }

        return $findings;
    }

    /**
     * $html as one line per node, the same for two documents a browser
     * builds the same tree from: attributes sorted, entities decoded,
     * comments left out, `<br>` and `<br />` alike.
     */
    public static function canonical(string $html): string
    {
        return self::describe(self::body($html), '');
    }

    private static function addressesAllowed(string $attribute, string $value): bool
    {
        // A candidate in `srcset` ends at white space; its descriptor (`2x`)
        // has no colon and passes as an address without a scheme.
        $addresses = $attribute === 'srcset' ? (preg_split('/[\s,]+/', trim($value)) ?: []) : [$value];

        foreach ($addresses as $address) {
            // Browsers drop control characters and white space inside a scheme.
            $address = (string) preg_replace('/[\x00-\x20]+/', '', $address);

            if (str_contains($address, '\\')) {
                return false;
            }

            if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $address, $match) === 1
                && ! in_array(strtolower($match[1]), Allowed::SCHEMES[$attribute], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<object>
     */
    private static function elements(string $html): array
    {
        return iterator_to_array(self::body($html)->getElementsByTagName('*'), false);
    }

    private static function body(string $html): object
    {
        $page = '<!doctype html><html><head></head><body>'.$html.'</body></html>';

        if (class_exists(HTMLDocument::class)) {
            return HTMLDocument::createFromString($page, LIBXML_NOERROR)->body;
        }

        return (new HTML5(['disable_html_ns' => false]))
            ->loadHTML($page)
            ->getElementsByTagName('body')
            ->item(0);
    }

    private static function describe(object $node, string $indent): string
    {
        $lines = '';
        $text = '';

        $flush = function () use (&$lines, &$text, $indent): void {
            if ($text !== '') {
                $lines .= $indent.json_encode($text, JSON_UNESCAPED_UNICODE)."\n";
                $text = '';
            }
        };

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE || $child->nodeType === XML_CDATA_SECTION_NODE) {
                $text .= $child->nodeValue;
            } elseif ($child->nodeType === XML_ELEMENT_NODE) {
                $flush();

                $attributes = [];
                foreach ($child->attributes as $attribute) {
                    $attributes[strtolower($attribute->name)] = (string) $attribute->value;
                }
                ksort($attributes);

                $lines .= $indent.'<'.strtolower((string) $child->localName);
                foreach ($attributes as $key => $value) {
                    $lines .= ' '.$key.'='.json_encode($value, JSON_UNESCAPED_UNICODE);
                }
                $lines .= ">\n".self::describe($child, $indent.'  ');
            }
        }

        $flush();

        return $lines;
    }
}
