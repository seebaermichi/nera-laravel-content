<?php

namespace NeraStatic\LaravelContent\View\Components;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use NeraStatic\LaravelContent\Nera;

/**
 * `<x-nera::stack name="opening_hours" />`: the HTML of a stack, without an
 * element around it.
 */
final class Stack extends Component
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $locale = null,
    ) {}

    /**
     * Never a string, which Blade would compile as a template. A stack that
     * is missing leaves its place empty: it is a part of a page, and the
     * rest of the page is there.
     */
    public function render(): Htmlable
    {
        $stack = app(Nera::class)->stack($this->name, $this->locale);

        if ($stack === null) {
            app('log')->warning('Nera: a stack is missing, so its place stays empty.', ['stack' => $this->name, 'locale' => $this->locale ?? app()->getLocale()]);
        }

        return $stack ?? new HtmlString('');
    }
}
