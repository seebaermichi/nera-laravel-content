<?php

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use NeraStatic\LaravelContent\Exceptions\PageNotFound;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Page;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
 * Nera::page() and the page object.
 */

beforeEach(function () {
    $this->site([
        'config/app.yaml' => "lang: en\ncontent: {}\n",
        'pages/imprint.md' => "---\ntitle: Imprint\nupdated: 2026-12-27\nseo:\n    image: /img/a.png\n---\n# Imprint\n\nText & more\n",
        'pages/de/imprint.md' => "---\nlang: de\ntitle: Impressum\n---\n# Impressum\n",
        'pages/de/legal/terms.md' => "---\nlang: de\n---\n# AGB\n",
    ]);
});

it('returns the page for the current locale', function () {
    expect(Nera::page('imprint'))->toBeInstanceOf(Page::class)
        ->and(Nera::page('imprint')->meta('title'))->toBe('Imprint');

    app()->setLocale('de');

    expect(Nera::page('imprint')->meta('title'))->toBe('Impressum');
});

it('returns the page for a locale given by name', function () {
    expect(Nera::page('imprint', 'de')->meta('title'))->toBe('Impressum')
        ->and(Nera::page('imprint', 'en')->meta('title'))->toBe('Imprint');
});

it('returns the rendered body from html()', function () {
    $page = Nera::page('imprint');

    expect($page->html())->toBe("<h1>Imprint</h1>\n<p>Text &amp; more</p>\n")
        ->and($page)->toBeInstanceOf(Htmlable::class)
        ->and($page->toHtml())->toBe($page->html())
        ->and((string) $page)->toBe($page->html())
        ->and(Blade::render('{{ $page }}', ['page' => $page]))->toBe($page->html());
});

it('returns one frontmatter value from meta(key), the default when it is missing, and everything from meta()', function () {
    $page = Nera::page('imprint');

    expect($page->meta('title'))->toBe('Imprint')
        ->and($page->meta('seo.image'))->toBe('/img/a.png')
        ->and($page->meta('updated'))->toBeInstanceOf(DateTimeImmutable::class)
        ->and($page->meta('missing'))->toBeNull()
        ->and($page->meta('missing', 'default'))->toBe('default')
        ->and(array_keys($page->meta()))->toBe(['title', 'updated', 'seo']);
});

it('knows its name, locale and path', function () {
    $page = Nera::page('legal/terms', 'de');

    expect([$page->name, $page->locale, $page->path])->toBe(['legal/terms', 'de', 'pages/de/legal/terms.md']);
});

it('throws PageNotFound, a 404, for a missing page', function () {
    expect(fn () => Nera::page('missing'))->toThrow(PageNotFound::class)
        ->and(fn () => Nera::page('missing'))->toThrow(NotFoundHttpException::class);
});

it('tells with Nera::has() whether a page exists', function () {
    expect(Nera::has('imprint'))->toBeTrue()
        ->and(Nera::has('legal/terms'))->toBeFalse()
        ->and(Nera::has('legal/terms', 'de'))->toBeTrue()
        ->and(Nera::has('missing'))->toBeFalse();
});
