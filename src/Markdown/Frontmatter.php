<?php

namespace NeraStatic\LaravelContent\Markdown;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Splits a page file into frontmatter and body the way Nera does.
 *
 * @internal
 */
final class Frontmatter
{
    /**
     * @return array{meta: array<string, mixed>, body: string}
     */
    public static function split(string $file): array
    {
        $page = self::read($file);

        return ['meta' => $page['meta'], 'body' => $page['body']];
    }

    /**
     * The same, with the reason when the YAML could not be read.
     *
     * @return array{meta: array<string, mixed>, body: string, error: ?string}
     */
    public static function read(string $file): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $file));

        if ($lines[0] !== '---') {
            return ['meta' => [], 'body' => $file, 'error' => null];
        }

        $end = array_search('---', array_slice($lines, 1), true);
        $yaml = implode("\n", array_slice($lines, 1, $end === false ? null : (int) $end));
        $body = $end === false ? '' : implode("\n", array_slice($lines, (int) $end + 2));

        try {
            $meta = Yaml::parse($yaml, Yaml::PARSE_DATETIME);
        } catch (ParseException $e) {
            return ['meta' => [], 'body' => $body, 'error' => $e->getMessage()];
        }

        if (! is_array($meta) || array_is_list($meta)) {
            return ['meta' => [], 'body' => $body, 'error' => null];
        }

        /** @var array<string, mixed> $meta */
        $meta = self::dates($meta);

        return ['meta' => $meta, 'body' => $body, 'error' => null];
    }

    /**
     * Every date as an immutable one in UTC, as Nera makes a `Date` of it.
     *
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private static function dates(array $values): array
    {
        foreach ($values as $key => $value) {
            if ($value instanceof DateTimeInterface) {
                $values[$key] = DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'));
            } elseif (is_array($value)) {
                $values[$key] = self::dates($value);
            }
        }

        return $values;
    }
}
