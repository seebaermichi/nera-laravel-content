<?php

use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Markdown\Elements;
use NeraStatic\LaravelContent\Markdown\Renderer;
use NeraStatic\LaravelContent\Tests\Support\Allowed;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;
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

it('removes all raw HTML with an empty list and keeps its text', function () {
    $markdown = "Text <b>bold</b> and <a href=\"/x\">a link</a>.\n\n<div class=\"box\">\nA block\n</div>\n\nAfter **it**.\n";

    expect((new Renderer([]))->render($markdown))->toBe("<p>Text bold and a link.</p>\n<p>After <strong>it</strong>.</p>\n");
});

it('treats false like an empty list', function () {
    $markdown = "Text <b>bold</b>.\n\n<script>alert(1)</script>\n";

    expect((new Renderer(false))->render($markdown))->toBe((new Renderer([]))->render($markdown))
        ->and((new Renderer(false))->render($markdown))->toBe("<p>Text bold.</p>\n");
});

it('keeps a listed element with its fixed attributes and drops every other attribute', function (array $list, string $markdown, string $expected) {
    expect(Html::canonical(rtrim((new Renderer($list))->render($markdown), "\n")))->toBe(Html::canonical($expected));
})->with([
    'a link' => [
        ['a'],
        '<a href="/x" title="t" target="_blank" rel="noopener" hreflang="de" class="button" lang="de" dir="ltr" id="i" name="n" style="color:red" data-x="1" onclick="alert(1)" download>x</a>',
        '<p><a href="/x" title="t" target="_blank" rel="noopener" hreflang="de" class="button" lang="de" dir="ltr">x</a></p>',
    ],
    'a picture' => [
        ['picture', 'source', 'img'],
        "<picture class=\"hero\" id=\"hero\">\n<source srcset=\"/a.png 1x, https://example.com/b.png 2x\" media=\"(max-width: 640px)\" type=\"image/png\" sizes=\"100vw\" onerror=\"alert(1)\">\n<img class=\"image\" src=\"/c.png\" alt=\"c\" width=\"10\" height=\"20\" loading=\"lazy\" srcset=\"/d.png 2x\" sizes=\"50vw\" usemap=\"#m\">\n</picture>",
        "<picture class=\"hero\">\n<source srcset=\"/a.png 1x, https://example.com/b.png 2x\" media=\"(max-width: 640px)\" type=\"image/png\" sizes=\"100vw\">\n<img class=\"image\" src=\"/c.png\" alt=\"c\" width=\"10\" height=\"20\" loading=\"lazy\" srcset=\"/d.png 2x\" sizes=\"50vw\">\n</picture>",
    ],
    'a list and a table' => [
        ['ol', 'li', 'td', 'th', 'details', 'time'],
        '<ol start="3" reversed type="a" compact><li value="5" data-x="1">x</li></ol><table><tbody><tr><th colspan="2" rowspan="1" scope="col" style="text-align:right" abbr="x">h</th><td colspan="2" rowspan="1" style="text-align:center;color:red">d</td></tr></tbody></table><details open name="n"><time datetime="2026-12-27" id="t">now</time></details>',
        '<ol start="3" reversed type="a"><li value="5">x</li></ol><table><tbody><tr><th colspan="2" rowspan="1" scope="col" style="text-align:right">h</th><td colspan="2" rowspan="1">d</td></tr></tbody></table><details open><time datetime="2026-12-27">now</time></details>',
    ],
    'what Markdown writes, raw and not listed' => [
        ['a'],
        '<strong class="big" title="t">s</strong> <code class="language-php">c</code> <code class="fixed">d</code> <img src="/x.png" alt="x" title="t" class="image" srcset="/y.png 2x">',
        '<p><strong>s</strong> <code class="language-php">c</code> <code>d</code> <img src="/x.png" alt="x" title="t"></p>',
    ],
    'code when it is listed' => [
        ['code'],
        '<code class="fixed" title="t" id="i">c</code>',
        '<p><code class="fixed" title="t">c</code></p>',
    ],
]);

it('keeps the text of an element that is not listed', function () {
    $html = (new Renderer(['a']))->render("<div class=\"box\">\n\nMarkdown **in** a <span>block</span> with <a href=\"/x\">a <u>link</u></a>.\n\n</div>\n");

    expect(Html::canonical(trim($html)))->toBe(Html::canonical('<p>Markdown <strong>in</strong> a block with <a href="/x">a link</a>.</p>'));
});

it('removes script, style and the other never-allowed elements with their content', function (string $element) {
    $html = (new Renderer([$element, 'a', 'div']))->render("Before <{$element}>inside</{$element}> after.\n\n<div><{$element}>inside</{$element}></div>\n");

    expect($html)->not->toContain('inside')
        ->and($html)->not->toContain('<'.$element)
        ->and($html)->toContain('Before')
        ->and($html)->toContain('after.');
})->with(['script', 'style', 'iframe', 'object', 'svg', 'form', 'math', 'template', 'noscript', 'textarea', 'select', 'title', 'audio', 'video', 'canvas', 'applet', 'noembed', 'noframes']);

it('ignores a never-allowed or unknown name in the list', function () {
    $markdown = "<a href=\"/x\">x</a> <button>b</button> <x-evil>e</x-evil> <script>alert(1)</script> <embed src=\"/x\">\n";
    $list = ['script', 'embed', 'button', 'x-evil', 'A', '', 12, null, ['a'], 'a'];

    expect((new Renderer($list))->render($markdown))->toBe((new Renderer(['a']))->render($markdown))
        ->and((new Renderer(['script', 'button', 12]))->render($markdown))->toBe((new Renderer([]))->render($markdown))
        ->and(Elements::listed($list))->toBe(['a'])
        ->and(Elements::ignored($list))->toBe(['script', 'embed', 'button', 'x-evil', 'A', '', 'int', 'null', 'array']);
});

it('drops the address of a Markdown link or image with a scheme that is not allowed', function (array|false $list) {
    $renderer = new Renderer($list);

    expect(Html::canonical($renderer->render("[x](javascript:alert(1))\n")))->toBe(Html::canonical('<p><a>x</a></p>'."\n"))
        ->and(Html::canonical($renderer->render("[x](data:text/html,x \"t\")\n")))->toBe(Html::canonical('<p><a title="t">x</a></p>'."\n"))
        ->and(Html::canonical($renderer->render("![x](data:image/png;base64,AAAA)\n")))->toBe(Html::canonical('<p><img alt="x"></p>'."\n"))
        ->and(Html::canonical($renderer->render("![x](mailto:a@example.com)\n")))->toBe(Html::canonical('<p><img alt="x"></p>'."\n"))
        ->and(Html::canonical($renderer->render("<file:///etc/passwd>\n")))->toBe(Html::canonical('<p><a>file:///etc/passwd</a></p>'."\n"));
})->with(['empty list' => [[]], 'false' => [false], 'a list' => [['a']]]);

it('keeps every address that is allowed', function (array $list) {
    $markdown = "[a](https://example.com/a?b=1&c=2#d) [b](http://example.com) [c](mailto:a@example.com) [d](tel:+4930123) [e](/path) [f](page) [g](#anchor) [h](?a=1) [i](//example.com/path) ![j](/j.png) ![k](https://example.com/k.png)\n";
    // With a list the sanitizer writes `+` and `=` as entities; the address is the same.
    $html = html_entity_decode((new Renderer($list))->render($markdown));

    expect(substr_count($html, 'href="'))->toBe(9)
        ->and(substr_count($html, 'src="'))->toBe(2)
        ->and($html)->toContain('href="tel:+4930123"')
        ->and($html)->toContain('href="//example.com/path"');
})->with(['empty list' => [[]], 'a list' => [['a']]]);

it('closes what a page leaves open, so the layout around it stays whole', function () {
    $html = (new Renderer(['div', 'a', 'span']))->render("<div class=\"box\">\n\nText <span>open <a href=\"/x\">link\n\nMore\n");

    expect(substr_count($html, '<div'))->toBe(substr_count($html, '</div>'))
        ->and(substr_count($html, '<span'))->toBe(substr_count($html, '</span>'))
        ->and(substr_count($html, '<a '))->toBe(substr_count($html, '</a>'))
        ->and(Html::canonical('<main>'.$html.'</main><footer>f</footer>'))->toEndWith("<footer>\n  \"f\"\n");
});

it('leaves no stray end tag that would close the layout around the page', function () {
    $html = (new Renderer(['div']))->render("Text\n\n</div></main></body>\n\nMore\n");

    expect($html)->not->toContain('</div>')
        ->and($html)->not->toContain('</main>')
        ->and($html)->toContain('More');
});

it('removes comments', function (array $list) {
    $html = (new Renderer($list))->render("Text <!-- inline --> more.\n\n<!-- a block\nover lines -->\n\nEnd.\n");

    expect($html)->not->toContain('<!--')
        ->and($html)->not->toContain('inline')
        ->and($html)->not->toContain('over lines')
        ->and($html)->toContain('End.');
})->with(['empty list' => [[]], 'a list' => [['a']]]);

it('never runs Blade in a page', function (array $list) {
    $text = html_entity_decode((new Renderer($list))->render((string) file_get_contents(__DIR__.'/../fixtures/markdown/blade-and-templates.md')), ENT_QUOTES | ENT_HTML5);
    $html = str_replace('<x-nera::content page="imprint" />', '', $text);

    expect($text)->toContain('<x-nera::content page="imprint" />')
        ->and($html)->toContain("{{ config('app.key') }}")
        ->and($html)->toContain('{!! $html !!}')
        ->and($html)->toContain("@php echo 'x'; @endphp")
        ->and($html)->toContain("@include('secrets')")
        ->and($html)->not->toContain('<x-nera');
})->with(['empty list' => [[]], 'a list' => [['a']]]);

it('treats raw HTML in the live way exactly as in the release', function (array|false $html) {
    $attacks = require __DIR__.'/../fixtures/attacks.php';
    $markdown = (string) file_get_contents(__DIR__.'/../fixtures/markdown/raw-html.md')."\n\n".implode("\n\n", $attacks);
    config(['nera.html' => $html, 'nera.cache' => false]);

    // The same file twice: in the release, and on the content branch.
    $this->site(['pages/raw.md' => $markdown, 'pages/release-only.md' => 'x']);
    $release = Nera::page('raw')->html();

    $this->live();
    (new FakeHost)->commit(['pages/raw.md' => $markdown]);
    $this->artisan('nera:sync')->assertExitCode(0);

    // Read from the fetched state, not from the release again.
    expect(Nera::has('release-only'))->toBeFalse()
        ->and(Nera::page('raw')->html())->toBe($release)
        ->and($release)->not->toContain('<script')
        ->and(str_contains($release, '<span') || str_contains($release, '<div'))->toBe(is_array($html) && in_array('span', $html, true));
})->with([
    'an empty list' => [[]],
    'false' => [false],
    'one element' => [['a']],
    'a long list, with names that cannot be allowed' => [['a', 'span', 'div', 'picture', 'source', 'details', 'summary', 'script', 'style', 'iframe', 'svg', 'form']],
]);
