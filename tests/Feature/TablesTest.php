<?php

use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Markdown\Renderer;
use NeraStatic\LaravelContent\Markdown\Tables;

/*
 * The alignment of a table column: a `style` attribute, as markdown-it
 * writes it, and a class beside it for an app whose content security policy
 * blocks `style` attributes.
 */

const TABLE = "| Item | Price | Note |\n|:-----|------:|:----:|\n| Tea | 2 | hot |\n| Milk | 1 | — |\n\n| Plain |\n|-------|\n| x |\n";

beforeEach(function () {
    config(['nera.cache' => false]);
});

it('adds a class to every aligned cell of a page', function () {
    $this->site(['pages/prices.md' => TABLE]);

    $html = Nera::page('prices')->html();

    expect($html)->toContain('<th style="text-align:left" class="nera-align-left">Item</th>')
        ->toContain('<th style="text-align:right" class="nera-align-right">Price</th>')
        ->toContain('<th style="text-align:center" class="nera-align-center">Note</th>')
        ->toContain('<td style="text-align:right" class="nera-align-right">2</td>')
        ->toContain('<td style="text-align:center" class="nera-align-center">—</td>')
        ->toContain('<th>Plain</th>')
        ->toContain('<td>x</td>')
        ->and(substr_count($html, 'class="nera-align-'))->toBe(9);
});

it('leaves the renderer as it is, so its output stays what markdown-it writes', function () {
    expect((new Renderer([]))->render(TABLE))->not->toContain('class=')
        ->and(Tables::apply((new Renderer([]))->render(TABLE)))->toContain('class="nera-align-right"');
});

it('adds the class with a list of raw HTML too, also to a raw cell that has classes of its own', function () {
    config(['nera.html' => ['td', 'th', 'span']]);
    $this->site(['pages/prices.md' => TABLE."\n<table><tr><td class=\"price big\" style=\"text-align:right\" colspan=\"2\">3</td><td style=\"text-align:right;color:red\">4</td><td class=\"nera-align-left\" style=\"text-align:left\">5</td></tr></table>\n"]);

    $html = Nera::page('prices')->html();

    expect($html)->toContain('<td style="text-align:right" class="nera-align-right">2</td>')
        ->toContain('class="price big nera-align-right"')
        ->toContain('>4</td>')
        ->not->toContain('color:red')
        ->toContain('<td class="nera-align-left" style="text-align:left">5</td>');
});

it('changes no text that only looks like a cell', function () {
    $this->site(['pages/prices.md' => "`<td style=\"text-align:right\">`\n\n    <td style=\"text-align:right\">\n\nA <td style=\"text-align:right\"> in a sentence.\n"]);

    expect(Nera::page('prices')->html())->not->toContain('nera-align');
});

it('caches the class with the page', function () {
    config(['nera.cache' => null, 'cache.default' => 'array']);
    $this->site(['pages/prices.md' => TABLE]);

    expect(Nera::page('prices')->html())->toBe(Nera::page('prices')->html())->toContain('nera-align-right');
});
