<?php

use NeraStatic\LaravelContent\AppYaml;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Facades\Nera;

/*
 * config/app.yaml: the `content` block and `lang`.
 */

it('reads lang, content.pages and content.assets from config/app.yaml', function () {
    $this->site([
        'config/app.yaml' => "name: App\nlang: de\ncontent:\n    pages: texts\n    assets: media\n",
        'texts/imprint.md' => "# Impressum\n",
    ]);

    $appYaml = Nera::appYaml();

    expect($appYaml->lang)->toBe('de')
        ->and($appYaml->pages)->toBe('texts')
        ->and($appYaml->assets)->toBe('media')
        ->and(Nera::page('imprint', 'de')->path)->toBe('texts/imprint.md');
});

it('uses pages and assets when the block or one of its keys is missing', function (string $yaml, string $pages, string $assets) {
    $appYaml = AppYaml::parse($yaml);

    expect([$appYaml->pages, $appYaml->assets])->toBe([$pages, $assets]);
})->with([
    'no block' => ["lang: en\n", 'pages', 'assets'],
    'empty block' => ["content: {}\n", 'pages', 'assets'],
    'block without a value' => ["lang: en\ncontent:\n", 'pages', 'assets'],
    'only pages' => ["content:\n    pages: texts\n", 'texts', 'assets'],
    'only assets' => ["content:\n    assets: media\n", 'pages', 'media'],
    'empty file' => ['', 'pages', 'assets'],
]);

it('uses the fallback locale of the app when lang is missing', function () {
    $this->site(['config/app.yaml' => "content: {}\n", 'pages/imprint.md' => "# Imprint\n"]);
    config(['app.fallback_locale' => 'fr']);

    expect(Nera::appYaml()->lang)->toBeNull()
        ->and(Nera::lang())->toBe('fr')
        ->and(Nera::has('imprint', 'fr'))->toBeTrue()
        ->and(Nera::has('imprint', 'en'))->toBeFalse();
});

it('works without a config/app.yaml', function () {
    $this->site(['pages/imprint.md' => "# Imprint\n"]);

    expect(Nera::page('imprint')->html())->toBe("<h1>Imprint</h1>\n")
        ->and(Nera::appYaml()->hasBlock)->toBeFalse();
});

it('accepts a nested folder like docs/site/pages', function () {
    $this->site([
        'config/app.yaml' => "lang: en\ncontent:\n    pages: docs/site/pages\n    assets: docs/site/assets\n",
        'docs/site/pages/imprint.md' => "# Imprint\n",
    ]);

    expect(Nera::page('imprint')->path)->toBe('docs/site/pages/imprint.md');
});

it('refuses a folder that is absolute, empty, leaves the repository or starts with a dot', function (string $folder) {
    expect(fn () => AppYaml::parse("content:\n    pages: {$folder}\n"))
        ->toThrow(InvalidConfiguration::class, 'config/app.yaml, key `content.pages`');
})->with([
    'absolute' => ['/var/pages'],
    'empty' => ["''"],
    'parent' => ['../pages'],
    'parent inside' => ['docs/../../pages'],
    'current' => ['./pages'],
    'hidden' => ['.pages'],
    'hidden inside' => ['docs/.git/pages'],
    'trailing slash' => ['pages/'],
    'empty segment' => ['docs//pages'],
    'backslash' => ['"docs\\\\pages"'],
    'a list' => ['[pages]'],
    'a number' => ['12'],
]);

it('refuses pages and assets that are the same folder or lie inside each other', function (string $pages, string $assets) {
    expect(fn () => AppYaml::parse("content:\n    pages: {$pages}\n    assets: {$assets}\n"))
        ->toThrow(InvalidConfiguration::class, 'config/app.yaml, key `content`');
})->with([
    'the same' => ['content', 'content'],
    'assets in pages' => ['pages', 'pages/assets'],
    'pages in assets' => ['assets/pages', 'assets'],
]);

it('counts a content block without a value as the block and knows which entries are missing', function () {
    expect(AppYaml::parse("content:\n")->hasBlock)->toBeTrue()
        ->and(AppYaml::parse("content:\n")->missing)->toBe(['lang', 'content.pages', 'content.assets'])
        ->and(AppYaml::parse("lang: en\ncontent: {}\n")->missing)->toBe(['content.pages', 'content.assets'])
        ->and(AppYaml::parse("content:\n    pages: texts\n")->missing)->toBe(['lang', 'content.assets'])
        ->and(AppYaml::parse("lang: en\ncontent:\n    pages: a\n    assets: b\n")->missing)->toBe([])
        ->and(AppYaml::parse("lang: en\n")->hasBlock)->toBeFalse();
});

it('accepts two folders of which one name begins like the other', function () {
    expect(AppYaml::parse("content:\n    pages: pages\n    assets: pages-assets\n")->assets)->toBe('pages-assets');
});

it('refuses a content block that is no mapping', function (string $yaml) {
    expect(fn () => AppYaml::parse($yaml))->toThrow(InvalidConfiguration::class, 'config/app.yaml, key `content`');
})->with([
    'a string' => ["content: pages\n"],
    'a list' => ["content:\n    - pages\n"],
    'a number' => ["content: 1\n"],
]);

it('names the file and the key when the YAML does not parse', function () {
    $this->site(['config/app.yaml' => "lang: [en\n", 'pages/imprint.md' => "# Imprint\n"]);

    expect(fn () => Nera::page('imprint'))->toThrow(InvalidConfiguration::class, 'config/app.yaml: the YAML does not parse');
});
