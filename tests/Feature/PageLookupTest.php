<?php

use NeraStatic\LaravelContent\Exceptions\PageNotFound;
use NeraStatic\LaravelContent\Facades\Nera;

/*
 * From locale and page name to a file.
 */

beforeEach(function () {
    $this->site([
        'config/app.yaml' => "lang: en\ncontent: {}\n",
        'pages/imprint.md' => "# Imprint\n",
        'pages/legal/terms.md' => "# Terms\n",
        'pages/only-english.md' => "# English\n",
        'pages/de/imprint.md' => "---\nlang: de\n---\n# Impressum\n",
        'pages/de/legal/terms.md' => "---\nlang: de\n---\n# AGB\n",
        'pages/de/untagged.md' => "# Ohne lang\n",
        'pages/de_AT/imprint.md' => "---\nlang: de_AT\n---\n# Impressum (AT)\n",
    ]);
});

it('finds a page of the default language directly in the content folder', function () {
    expect(Nera::page('imprint', 'en')->path)->toBe('pages/imprint.md');
});

it('finds a page of another language in the folder named like the locale', function () {
    expect(Nera::page('imprint', 'de')->path)->toBe('pages/de/imprint.md');
});

it('finds a page in a folder named like a locale with a region (de_AT)', function () {
    app()->setLocale('de_AT');

    expect(Nera::page('imprint')->path)->toBe('pages/de_AT/imprint.md')
        ->and(Nera::page('imprint')->html())->toBe("<h1>Impressum (AT)</h1>\n");
});

it('finds a page in a subfolder (legal/terms)', function () {
    expect(Nera::page('legal/terms', 'en')->path)->toBe('pages/legal/terms.md')
        ->and(Nera::page('legal/terms', 'de')->path)->toBe('pages/de/legal/terms.md');
});

it('does not fall back to the default language when the page is missing in a language', function () {
    expect(Nera::has('only-english', 'en'))->toBeTrue()
        ->and(Nera::has('only-english', 'de'))->toBeFalse()
        ->and(Nera::has('imprint', 'fr'))->toBeFalse()
        ->and(Nera::has('imprint', 'de_CH'))->toBeFalse();
});

it('is no page when the file in a language folder does not name that language in lang', function () {
    expect(Nera::has('untagged', 'de'))->toBeFalse();
});

it('is no page in the default language when the name leads into a language folder (de/imprint)', function () {
    expect(Nera::has('de/imprint', 'en'))->toBeFalse()
        ->and(Nera::has('de/untagged', 'en'))->toBeTrue();
});

it('is no page in the default language when its lang names another language', function () {
    $this->site(['pages/misplaced.md' => "---\nlang: de\n---\n# Falsch\n"]);

    expect(Nera::has('misplaced', 'en'))->toBeFalse()
        ->and(Nera::has('misplaced', 'de'))->toBeFalse();
});

it('is no page when the name holds .., a backslash, a null byte, an empty segment or a leading dot', function (string $name) {
    $this->site([
        'secret.md' => "# Secret\n",
        'pages/.hidden.md' => "# Hidden\n",
        'pages/.git/config.md' => "# Git\n",
        'pages/legal/.draft.md' => "# Draft\n",
    ]);

    expect(Nera::has($name, 'en'))->toBeFalse();
})->with([
    'empty' => [''],
    'parent' => ['../secret'],
    'parent inside' => ['legal/../imprint'],
    'parent deep' => ['legal/../../secret'],
    'current' => ['./imprint'],
    'backslash' => ['legal\\terms'],
    'backslash parent' => ['..\\secret'],
    'null byte' => ["imprint\0"],
    'null byte inside' => ["imprint\0/../../secret"],
    'control character' => ["imprint\n"],
    'empty segment' => ['legal//terms'],
    'leading slash' => ['/imprint'],
    'trailing slash' => ['imprint/'],
    'leading dot' => ['.hidden'],
    'hidden folder' => ['.git/config'],
    'hidden in a folder' => ['legal/.draft'],
    'absolute' => ['/etc/passwd'],
]);

it('is no page when the locale would lead out of the content folder', function (string $locale) {
    $this->site(['other/imprint.md' => "# Other\n", 'pages/de/at/imprint.md' => "---\nlang: de/at\n---\n# x\n"]);

    expect(Nera::has('imprint', $locale))->toBeFalse();
})->with(['parent' => ['../other'], 'nested' => ['de/at'], 'empty' => [''], 'dot' => ['.'], 'hidden' => ['.de']]);

it('is no page when the name ends in .md or the file has another extension', function () {
    $this->site([
        'pages/notes.txt' => "# Notes\n",
        'pages/page.html' => "<h1>Page</h1>\n",
        'pages/readme.md.md' => "# Readme\n",
        'pages/folder.md/inner.md' => "# Inner\n",
    ]);

    expect(Nera::has('imprint.md', 'en'))->toBeFalse()
        ->and(Nera::has('readme.md', 'en'))->toBeFalse()
        ->and(Nera::has('notes', 'en'))->toBeFalse()
        ->and(Nera::has('notes.txt', 'en'))->toBeFalse()
        ->and(Nera::has('page', 'en'))->toBeFalse()
        ->and(Nera::has('legal', 'en'))->toBeFalse()
        ->and(Nera::has('folder', 'en'))->toBeFalse();
});

it('is no page when a symbolic link leads out of the content folder', function () {
    $site = $this->site(['secret.md' => "# Secret\n", 'outside/inner.md' => "# Inner\n"]);

    symlink($site.'/secret.md', $site.'/pages/linked.md');
    symlink($site.'/outside', $site.'/pages/linked-folder');
    symlink($site.'/pages/imprint.md', $site.'/pages/alias.md');

    expect(Nera::has('linked', 'en'))->toBeFalse()
        ->and(Nera::has('linked-folder/inner', 'en'))->toBeFalse()
        ->and(Nera::has('alias', 'en'))->toBeTrue();
});

it('answers a missing page with a 404', function () {
    expect(fn () => Nera::page('missing'))->toThrow(PageNotFound::class)
        ->and((new PageNotFound)->getStatusCode())->toBe(404);
});
