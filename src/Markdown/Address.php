<?php

namespace NeraStatic\LaravelContent\Markdown;

/**
 * The one rule for an address in a page: a scheme from a short list, or no
 * scheme at all, and never a backslash.
 *
 * @internal
 */
final class Address
{
    public const LINK = ['http', 'https', 'mailto', 'tel'];

    public const MEDIA = ['http', 'https'];

    /**
     * @param  list<string>  $schemes
     */
    public static function allowed(string $address, array $schemes): bool
    {
        // Browsers drop control characters and white space inside a scheme.
        $address = (string) preg_replace('/[\x00-\x20]+/', '', $address);

        if (str_contains($address, '\\')) {
            return false;
        }

        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $address, $match) === 1) {
            return in_array(strtolower($match[1]), $schemes, true);
        }

        return true;
    }

    /**
     * Whether every candidate of a `srcset` value is allowed.
     */
    public static function allowedInSrcset(string $srcset): bool
    {
        // A descriptor (`2x`, `800w`) has no colon and passes as an address
        // without a scheme.
        foreach (preg_split('/[\s,]+/', trim($srcset)) ?: [] as $candidate) {
            if (! self::allowed($candidate, self::MEDIA)) {
                return false;
            }
        }

        return true;
    }
}
