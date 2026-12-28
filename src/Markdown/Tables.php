<?php

namespace NeraStatic\LaravelContent\Markdown;

/**
 * A step after the renderer: a table cell that is aligned says so with a
 * class too (`nera-align-right`). An app whose content security policy
 * blocks `style` attributes aligns the column with it.
 *
 * @internal
 */
final class Tables
{
    public const CLASSES = ['left' => 'nera-align-left', 'center' => 'nera-align-center', 'right' => 'nera-align-right'];

    /**
     * HTML from the renderer in: every `<`, `>` and `"` of a text or a value
     * is escaped there, so a tag ends at the first `>`.
     */
    public static function apply(string $html): string
    {
        if (! str_contains($html, 'style="text-align:')) {
            return $html;
        }

        return (string) preg_replace_callback('/<(t[hd])((?:\s+[a-z-]+(?:="[^"]*")?)*)(\s*\/?>)/', function (array $tag): string {
            if (preg_match('/\sstyle="text-align:(left|center|right)"/', $tag[2], $style) !== 1) {
                return $tag[0];
            }

            $class = self::CLASSES[$style[1]];
            $count = 0;
            $attributes = preg_replace_callback(
                '/(\sclass=")([^"]*)"/',
                fn (array $found): string => $found[1].(in_array($class, explode(' ', $found[2]), true) ? $found[2] : ltrim($found[2].' '.$class)).'"',
                $tag[2],
                1,
                $count,
            );

            return '<'.$tag[1].($count === 1 ? $attributes : $tag[2].' class="'.$class.'"').$tag[3];
        }, $html);
    }
}
