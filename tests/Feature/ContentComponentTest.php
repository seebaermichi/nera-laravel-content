<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

/*
 * The Blade component <x-nera::content page="…" />.
 */

beforeEach(function () {
    $this->site([
        'config/app.yaml' => "lang: en\ncontent: {}\n",
        'pages/imprint.md' => "# Imprint\n",
        'pages/legal/terms.md' => "# Terms\n",
        'pages/de/imprint.md' => "---\nlang: de\n---\n# Impressum\n",
        'pages/blade.md' => (string) file_get_contents(__DIR__.'/../fixtures/markdown/blade-and-templates.md'),
    ]);
});

it('renders the page of the current locale without a wrapping element', function () {
    expect(Blade::render('<x-nera::content page="imprint" />'))->toBe("<h1>Imprint</h1>\n")
        ->and(Blade::render('<main><x-nera::content page="legal/terms" /></main>'))->toBe("<main><h1>Terms</h1>\n</main>");

    app()->setLocale('de');

    expect(Blade::render('<x-nera::content page="imprint" />'))->toBe("<h1>Impressum</h1>\n");
});

it('renders the page of a locale given as attribute', function () {
    expect(Blade::render('<x-nera::content page="imprint" locale="de" />'))->toBe("<h1>Impressum</h1>\n")
        ->and(Blade::render('<x-nera::content :page="$name" :locale="$locale" />', ['name' => 'imprint', 'locale' => 'en']))
        ->toBe("<h1>Imprint</h1>\n");
});

it('answers a missing page with a 404', function () {
    Route::get('/missing', fn () => Blade::render('<x-nera::content page="missing" />'));
    Route::get('/german', fn () => Blade::render('<x-nera::content page="legal/terms" locale="de" />'));
    Route::get('/imprint', fn () => Blade::render('<x-nera::content page="imprint" />'));

    $this->get('/missing')->assertNotFound();
    $this->get('/german')->assertNotFound();
    $this->get('/imprint')->assertOk()->assertSee('<h1>Imprint</h1>', false);
});

it('prints the HTML unescaped and compiles no Blade from it', function () {
    config(['app.key' => 'the-secret-key']);

    $html = Blade::render('<x-nera::content page="blade" />', ['html' => '<i>injected</i>']);

    expect($html)->toBe((string) file_get_contents(__DIR__.'/../fixtures/markdown/blade-and-templates.html'))
        ->and($html)->toContain('{{ config(')
        ->and($html)->toContain('@php echo')
        ->and($html)->not->toContain('the-secret-key')
        ->and($html)->not->toContain('injected');
});
