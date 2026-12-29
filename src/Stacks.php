<?php

namespace NeraStatic\LaravelContent;

/**
 * What the frontmatter of a stack says about it, by the rules of
 * `@nera-static/plugin-stacks`: its key, its group and its place in there.
 *
 * @internal
 *
 * @phpstan-type Stack array{name: string, locale: string, key: ?string, group: ?string, order: int|float|null}
 */
final class Stacks
{
    /**
     * Whether a file is a stack: the marker is an exact match.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function marked(array $meta): bool
    {
        return ($meta['type'] ?? null) === 'stack';
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{key: ?string, group: ?string, order: int|float|null, problems: list<string>}
     */
    public static function read(array $meta): array
    {
        $problems = [];
        $group = $meta['stack_group'] ?? null;
        $order = $meta['stack_order'] ?? null;
        $slug = $meta['slug'] ?? null;
        $title = $meta['title'] ?? null;

        if ($group !== null && ! is_string($group)) {
            $problems[] = 'its `stack_group` is no text, so it belongs to no group';
        }

        $group = is_string($group) && $group !== '' ? $group : null;

        // Infinity and "not a number" are numbers in YAML, but no place.
        if ($order !== null && ! is_int($order) && ! (is_float($order) && is_finite($order))) {
            $problems[] = 'its `stack_order` is no number, so it comes after those that have one';
            $order = null;
        }

        // A slug that is empty, 0 or false counts as none, as in the plugin.
        if (in_array($slug, [null, '', false, 0, 0.0], true)) {
            // The members of a group often share their title over the languages.
            $key = $group === null ? self::text($title) : null;
            $key = $key === null ? null : str_replace(' ', '_', mb_strtolower($key, 'UTF-8'));
        } else {
            $key = self::text($slug);
        }

        if ($key === null && $group === null) {
            $problems[] = 'it is a stack without a `slug`, a `title` or a `stack_group` that is text, so nothing can show it';
        }

        return ['key' => $key, 'group' => $group, 'order' => $order, 'problems' => $problems];
    }

    /**
     * The stacks of a group in a language: those with an order first,
     * ascending, the rest and ties by their file.
     *
     * @param  list<Stack>  $stacks  sorted by their file
     * @return list<Stack>
     */
    public static function group(array $stacks, string $group, string $locale): array
    {
        $members = array_values(array_filter(
            $stacks,
            fn (array $stack): bool => $stack['group'] === $group && $stack['locale'] === $locale,
        ));

        usort($members, fn (array $a, array $b): int => [$a['order'] === null, $a['order']] <=> [$b['order'] === null, $b['order']]);

        return $members;
    }

    /**
     * A value of the frontmatter as a key, or null: a date, a list or a
     * mapping gives none anybody would expect.
     */
    private static function text(mixed $value): ?string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_string($value), is_int($value), is_float($value) => (string) $value === '' ? null : (string) $value,
            default => null,
        };
    }
}
