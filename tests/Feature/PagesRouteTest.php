<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

/*
 * Route::neraPages().
 */

beforeEach(function () {
    $site = $this->site([
        'config/app.yaml' => "lang: en\ncontent: {}\n",
        'pages/index.md' => "# Start\n",
        'pages/imprint.md' => "---\ntitle: Imprint & more\ndescription: Who we are\n---\n# Imprint\n",
        'pages/legal/terms.md' => "# Terms\n",
        'pages/only-english.md' => "# English\n",
        'pages/de/imprint.md' => "---\nlang: de\ntitle: Impressum\n---\n# Impressum\n",
        'views/layout.blade.php' => '<title>{{ $page->meta(\'title\') }}</title><meta name="description" content="{{ $page->meta(\'description\') }}"><main>{!! $page->html() !!}</main>',
        'views/object.blade.php' => '{{ $page::class }} {{ $page->name }} {{ $page->locale }}',
    ]);

    View::addLocation($site.'/views');
});

it('serves every page of the content folder under the prefix in the layout', function () {
    Route::neraPages('/info', layout: 'layout');

    $this->get('/info/imprint')->assertOk()->assertContent(
        "<title>Imprint &amp; more</title><meta name=\"description\" content=\"Who we are\"><main><h1>Imprint</h1>\n</main>",
    );
    $this->get('/info/only-english')->assertOk()->assertSee('<h1>English</h1>', false);
});

it('hands the page object to the layout as $page', function () {
    Route::neraPages('/info', layout: 'object');

    $this->get('/info/legal/terms')->assertOk()->assertContent('NeraStatic\LaravelContent\Page legal/terms en');
});

it('serves a page in a subfolder', function () {
    Route::neraPages('/info', layout: 'layout');

    $this->get('/info/legal/terms')->assertOk()->assertSee('<h1>Terms</h1>', false);
});

it('serves the page index under the prefix itself', function (string $prefix) {
    Route::neraPages($prefix, layout: 'layout');

    $this->get($prefix)->assertOk()->assertSee('<h1>Start</h1>', false);
})->with(['/info', 'info', '/info/', '/']);

it('serves a page added after the routes were registered', function () {
    Route::neraPages('/info', layout: 'layout');
    $this->get('/info/new')->assertNotFound();

    $this->site(['pages/new.md' => "# New\n"]);

    $this->get('/info/new')->assertOk()->assertSee('<h1>New</h1>', false);
});

it('answers an unknown page with a 404', function (string $path) {
    Route::neraPages('/info', layout: 'layout');

    $this->get('/info/'.$path)->assertNotFound();
})->with(['missing', 'legal', 'imprint.md', '../config/app.yaml', '..%2Fconfig%2Fapp.yaml', '.env', 'legal//terms']);

it('answers a page of another language with a 404', function () {
    Route::neraPages('/info', layout: 'layout');

    $this->get('/info/de/imprint')->assertNotFound();

    app()->setLocale('de');

    $this->get('/info/imprint')->assertOk()->assertSee('<h1>Impressum</h1>', false);
    $this->get('/info/only-english')->assertNotFound();
});

it('takes the locale a middleware sets, also from a parameter of the prefix', function () {
    Route::aliasMiddleware('locale', function (Request $request, Closure $next) {
        app()->setLocale($request->route('locale'));

        return $next($request);
    });
    Route::neraPages('/{locale}/info', layout: 'layout')->middleware('locale');

    $this->get('/de/info/imprint')->assertOk()->assertSee('<h1>Impressum</h1>', false);
    $this->get('/en/info/imprint')->assertOk()->assertSee('<h1>Imprint</h1>', false);
});

it('returns the route, so middleware and a name can be added', function () {
    $route = Route::neraPages('/info', layout: 'layout')->name('info')->middleware('web');
    app('router')->getRoutes()->refreshNameLookups();

    expect($route)->toBeInstanceOf(Illuminate\Routing\Route::class)
        ->and($route->getName())->toBe('info')
        ->and($route->gatherMiddleware())->toBe(['web'])
        ->and(route('info', ['page' => 'legal/terms'], false))->toBe('/info/legal/terms')
        ->and(route('info', [], false))->toBe('/info');
});

it('can be cached, also twice and in a group with a namespace', function () {
    Route::neraPages('/info', layout: 'layout');
    Route::namespace('App\Http\Controllers')->prefix('more')->group(fn () => Route::neraPages('/help', layout: 'object'));

    $routes = app('router')->getRoutes();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    app('router')->setCompiledRoutes(unserialize(serialize($routes->compile())));

    $this->get('/info/imprint')->assertOk()->assertSee('<h1>Imprint</h1>', false);
    $this->get('/more/help/imprint')->assertOk()->assertSee('Page imprint en');
});
