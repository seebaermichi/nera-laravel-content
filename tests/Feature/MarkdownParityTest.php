<?php

use NeraStatic\LaravelContent\Markdown\Frontmatter;
use NeraStatic\LaravelContent\Markdown\Renderer;
use NeraStatic\LaravelContent\Tests\Support\Html;

/*
 * The package renders a page the way Nera does. tests/fixtures/markdown holds
 * Markdown files and, next to each, the HTML that markdown-it writes for it
 * (`node bin/fixtures.mjs`, from Nera's own renderer and frontmatter rule).
 */

/**
 * @return array<string, array{string}>
 */
function markdownFixtures(?bool $rawHtml = null): array
{
    $fixtures = [];

    foreach (glob(__DIR__.'/../fixtures/markdown/*.md') ?: [] as $file) {
        $base = substr($file, 0, -strlen('.md'));

        if ($rawHtml === null || $rawHtml === file_exists($base.'.strip.html')) {
            $fixtures[basename($base)] = [$base];
        }
    }

    return $fixtures;
}

it('has a collection to compare with', function () {
    expect(markdownFixtures())->not->toBeEmpty()
        ->and(markdownFixtures(rawHtml: true))->not->toBeEmpty();
});

it('renders the same HTML as markdown-it with an empty html list', function (string $base) {
    $expected = file_exists($base.'.strip.html') ? $base.'.strip.html' : $base.'.html';
    $page = Frontmatter::split((string) file_get_contents($base.'.md'));

    expect((new Renderer([]))->render($page['body']))->toBe(file_get_contents($expected));
})->with(markdownFixtures());

it('builds the same tree as markdown-it with a list, where the page has no raw HTML', function (string $base) {
    $page = Frontmatter::split((string) file_get_contents($base.'.md'));

    expect(Html::canonical((new Renderer(['a']))->render($page['body'])))
        ->toBe(Html::canonical((string) file_get_contents($base.'.html')));
})->with(markdownFixtures(rawHtml: false));

it('builds the same tree as markdown-it when the list names every element a page uses', function () {
    $base = __DIR__.'/../fixtures/markdown/raw-html';
    $html = ['a', 'picture', 'source', 'img', 'strong', 'br', 'span', 'div', 'details', 'summary'];

    expect(Html::canonical((new Renderer($html))->render((string) file_get_contents($base.'.md'))))
        ->toBe(Html::canonical((string) file_get_contents($base.'.html')));
});

it('reads the frontmatter as Nera does', function (string $base) {
    $page = Frontmatter::split((string) file_get_contents($base.'.md'));

    $meta = array_map(
        fn (mixed $value): mixed => $value instanceof DateTimeInterface ? $value->format('Y-m-d\TH:i:s.v\Z') : $value,
        $page['meta'],
    );

    $expected = file_exists($base.'.meta.json')
        ? json_decode((string) file_get_contents($base.'.meta.json'), true)
        : [];

    expect($meta)->toBe($expected);
})->with(markdownFixtures());
