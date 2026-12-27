<?php

namespace NeraStatic\LaravelContent;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Stringable;

/**
 * One page of the content folder in one language.
 */
final class Page implements Htmlable, Stringable
{
    private ?string $html = null;

    /**
     * @internal a page comes from `Nera::page()`
     *
     * @param  array<string, mixed>  $meta
     * @param  Closure(): string  $render
     */
    public function __construct(
        /** The page name, like `legal/terms`. */
        public readonly string $name,
        public readonly string $locale,
        /** The file, from the repository root, like `pages/de/legal/terms.md`. */
        public readonly string $path,
        private readonly array $meta,
        private readonly Closure $render,
    ) {}

    /**
     * The rendered body, without the frontmatter.
     */
    public function html(): string
    {
        return $this->html ??= ($this->render)();
    }

    /**
     * One value of the frontmatter (`title`, `seo.image`), or all of it.
     */
    public function meta(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->meta : data_get($this->meta, $key, $default);
    }

    public function toHtml(): string
    {
        return $this->html();
    }

    public function __toString(): string
    {
        return $this->html();
    }
}
