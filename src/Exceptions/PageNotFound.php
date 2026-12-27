<?php

namespace NeraStatic\LaravelContent\Exceptions;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PageNotFound extends NotFoundHttpException
{
    public static function named(string $name, string $locale): self
    {
        return new self("No page `{$name}` in the language `{$locale}`.");
    }
}
