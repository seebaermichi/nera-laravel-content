<?php

use Illuminate\Support\Facades\Log;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Markdown\Frontmatter;

/*
 * Frontmatter as Nera splits it; the collection is compared in MarkdownParityTest.
 */

it('returns an empty meta and the whole text for a file without frontmatter', function () {
    expect(Frontmatter::split("# Title\n\n---\n\nText\n"))->toBe(['meta' => [], 'body' => "# Title\n\n---\n\nText\n"]);
});

it('splits at the first line that is exactly ---', function () {
    expect(Frontmatter::split("---\ntitle: A\n---\nText\n\n---\n\nMore\n"))
        ->toBe(['meta' => ['title' => 'A'], 'body' => "Text\n\n---\n\nMore\n"]);
});

it('takes the rest of the file as frontmatter when the closing line is missing', function () {
    expect(Frontmatter::split("---\ntitle: A\nlang: de\n"))->toBe(['meta' => ['title' => 'A', 'lang' => 'de'], 'body' => '']);
});

it('does not read ---- or an indented --- as a fence', function (string $file) {
    expect(Frontmatter::split($file))->toBe(['meta' => [], 'body' => $file]);
})->with([
    'four dashes' => ["----\ntitle: A\n----\nText\n"],
    'indented' => [" ---\ntitle: A\n ---\nText\n"],
    'space after' => ["--- \ntitle: A\n---\nText\n"],
    'byte order mark' => ["\u{FEFF}---\ntitle: A\n---\nText\n"],
]);

it('does not close at ---- or an indented ---', function () {
    expect(Frontmatter::split("---\ntitle: A\n ---\n----\n---\nText\n")['body'])->toBe("Text\n");
});

it('reads an unquoted date as a date', function () {
    $meta = Frontmatter::split("---\nupdated: 2026-12-27\nquoted: '2026-12-27'\nlater: 2026-12-27T10:00:00+02:00\n---\n")['meta'];

    expect($meta['updated'])->toBeInstanceOf(DateTimeImmutable::class)
        ->and($meta['updated']->format(DATE_ATOM))->toBe('2026-12-27T00:00:00+00:00')
        ->and($meta['quoted'])->toBe('2026-12-27')
        ->and($meta['later']->format(DATE_ATOM))->toBe('2026-12-27T08:00:00+00:00');
});

it('returns an empty meta and still renders the body when the YAML does not parse', function () {
    $this->site(['pages/imprint.md' => "---\ntitle: [A\n---\n# Imprint\n"]);
    Log::spy();

    $page = Nera::page('imprint');

    expect($page->meta())->toBe([])
        ->and($page->html())->toBe("<h1>Imprint</h1>\n");

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'pages/imprint.md'));
});

it('returns an empty meta when the frontmatter is no mapping', function (string $yaml) {
    expect(Frontmatter::split("---\n{$yaml}\n---\nText\n"))->toBe(['meta' => [], 'body' => "Text\n"]);
})->with(['a list' => ['- a'], 'a text' => ['just text'], 'nothing' => ['']]);
