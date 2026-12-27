<?php

namespace NeraStatic\LaravelContent\View\Components;

use Illuminate\View\Component;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Page;

/**
 * `<x-nera::content page="imprint" />`: the HTML of a page, without an
 * element around it.
 */
final class Content extends Component
{
    public function __construct(
        public readonly string $page,
        public readonly ?string $locale = null,
    ) {}

    /**
     * The page itself, never a string: Blade would compile a string as a
     * template, and nothing in a page may run as Blade.
     */
    public function render(): Page
    {
        return app(Nera::class)->page($this->page, $this->locale);
    }
}
