<?php

use NeraStatic\LaravelContent\Markdown\Renderer;
use NeraStatic\LaravelContent\Tests\Support\Allowed;
use NeraStatic\LaravelContent\Tests\Support\Html;

/*
 * Raw HTML in a page (`html` in config/nera.php). tests/fixtures/attacks.php
 * is the collection of known attacks; each one is rendered with every setting
 * below, and the result may hold only the elements, attributes and addresses
 * the setting allows.
 */

/**
 * @return array<string, array{string}>
 */
function attacks(): array
{
    return array_map(fn (string $markdown): array => [$markdown], require __DIR__.'/../fixtures/attacks.php');
}

it('leaves nothing of an attack with an empty list', function (string $markdown) {
    $html = (new Renderer([]))->render($markdown);

    expect(Html::findings($html, Allowed::for([])))->toBe([]);
})->with(attacks());

it('leaves nothing of an attack with a list that allows links', function (string $markdown) {
    $html = (new Renderer(['a']))->render($markdown);

    expect(Html::findings($html, Allowed::for(['a'])))->toBe([]);
})->with(attacks());

it('leaves nothing of an attack with a list of every element, the forbidden ones included', function (string $markdown) {
    $list = [...array_keys(Allowed::LISTABLE), ...Allowed::NEVER, 'button', 'input', 'video', 'math', 'base'];
    $html = (new Renderer($list))->render($markdown);

    expect(Html::findings($html, Allowed::for($list)))->toBe([]);
})->with(attacks());

it('renders a page of any length whole', function () {
    $markdown = str_repeat("Ein Satz, der die Seite lang macht.\n\n", 3000)."Das Ende.\n";

    expect((new Renderer(['a']))->render($markdown))->toContain('Das Ende.');
});

it('removes all raw HTML with an empty list and keeps its text')->todo();
it('treats false like an empty list')->todo();
it('keeps a listed element with its fixed attributes and drops every other attribute')->todo();
it('keeps the text of an element that is not listed')->todo();
it('removes script, style and the other never-allowed elements with their content')->todo();
it('ignores a never-allowed or unknown name in the list')->todo();
it('drops the address of a Markdown link or image with a scheme that is not allowed')->todo();
it('closes what a page leaves open, so the layout around it stays whole')->todo();
it('removes comments')->todo();
it('never runs Blade in a page')->todo();
