<?php

namespace NeraStatic\LaravelContent\Exceptions;

use RuntimeException;

final class InvalidConfiguration extends RuntimeException
{
    public static function in(string $file, ?string $key, string $reason): self
    {
        return new self($key === null ? "{$file}: {$reason}" : "{$file}, key `{$key}`: {$reason}");
    }
}
