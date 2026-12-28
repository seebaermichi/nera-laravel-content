<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Events\ContentUpdated;
use NeraStatic\LaravelContent\Export\Exporter;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;

/*
 * The static export: neraStatic() and php artisan nera:export.
 */

beforeEach(function () {
    $site = $this->site([
        'config/app.yaml' => "lang: en\ncontent: {}\n",
        'pages/index.md' => "# Start\n",
        'pages/imprint.md' => "---\ntitle: Imprint\n---\n# Imprint\n",
        'pages/legal/terms.md' => "# Terms\n",
        'pages/legal/index.md' => "# Legal\n",
        'pages/only-english.md' => "# English\n",
        'pages/de/imprint.md' => "---\nlang: de\n---\n# Impressum\n",
        'pages/de/nur-deutsch.md' => "---\nlang: de\n---\n# Deutsch\n",
        'views/layout.blade.php' => '<main lang="{{ app()->getLocale() }}">{!! $page->html() !!}</main>',
        'views/imprint.blade.php' => '<body><x-nera::content page="imprint" /></body>',
        'views/form.blade.php' => '<form>@csrf</form><x-nera::content page="imprint" />',
        'public/index.php' => '',
    ]);

    View::addLocation($site.'/views');
    // The key is for the cookies of the `web` group.
    config(['app.url' => 'https://app.example', 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);

    Route::aliasMiddleware('locale', function (Request $request, Closure $next) {
        app()->setLocale($request->route('locale'));

        return $next($request);
    });

    $this->folder = $site.'/public/nera-static';

    // Every exported file, path below the folder => content.
    $this->files = function (): array {
        $files = [];

        if (is_dir($this->folder)) {
            foreach ((new Filesystem)->allFiles($this->folder, true) as $file) {
                $files[$file->getRelativePathname()] = $file->getContents();
            }
        }

        unset($files['.gitignore']);
        ksort($files);

        return $files;
    };

    $this->export = function (array $options = []): array {
        $exit = Artisan::call('nera:export', $options);

        return [$exit, Artisan::output()];
    };
});

it('writes every page of the marked collection route', function () {
    Route::neraPages('/info', layout: 'layout')->neraStatic();

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(0)
        ->and($output)->toContain('Wrote 5 pages to public/nera-static/.')
        ->and(($this->files)())->toEqual([
            'info/index.html' => "<main lang=\"en\"><h1>Start</h1>\n</main>",
            'info/imprint/index.html' => "<main lang=\"en\"><h1>Imprint</h1>\n</main>",
            'info/legal/index/index.html' => "<main lang=\"en\"><h1>Legal</h1>\n</main>",
            'info/legal/terms/index.html' => "<main lang=\"en\"><h1>Terms</h1>\n</main>",
            'info/only-english/index.html' => "<main lang=\"en\"><h1>English</h1>\n</main>",
        ])
        ->and(file_get_contents($this->folder.'/.gitignore'))->toBe("*\n");
});

it('writes what the app answers, byte for byte', function () {
    Route::neraPages('/info', layout: 'layout')->neraStatic();

    ($this->export)();

    expect(($this->files)()['info/imprint/index.html'])->toBe($this->get('/info/imprint')->getContent());
});

it('writes a route of the app that shows a page', function () {
    Route::view('/imprint', 'imprint')->middleware('web')->neraStatic();
    Route::view('/other', 'imprint');

    expect(($this->export)()[0])->toBe(0)
        ->and(($this->files)())->toEqual(['imprint/index.html' => "<body><h1>Imprint</h1>\n</body>"]);
});

it('writes the address / as the index.html of the folder itself, also of a collection route with the prefix /', function () {
    Route::neraPages('/', layout: 'layout')->neraStatic();

    expect(($this->export)()[0])->toBe(0)
        ->and(array_keys(($this->files)()))->toEqualCanonicalizing(['imprint/index.html', 'index.html', 'legal/index/index.html', 'legal/terms/index.html', 'only-english/index.html'])
        ->and(($this->files)()['index.html'])->toContain('<h1>Start</h1>');
});

it('does not export an address with a segment index.html, the name of every exported file', function () {
    Route::view('/', 'imprint')->neraStatic();
    Route::get('/index', fn () => '<p>index</p>')->neraStatic();
    Route::get('/a/index.html', fn () => '<p>file</p>')->neraStatic();

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', $output))->toContain('/a/index.html is not exported: a segment of the address is named index.html')
        ->and(($this->files)())->toEqual(['index.html' => "<body><h1>Imprint</h1>\n</body>", 'index/index.html' => '<p>index</p>']);
});

it('writes two languages from the values of a parameter', function () {
    Route::neraPages('/{locale}/info', layout: 'layout')->middleware('locale')->neraStatic(['locale' => ['en', 'de']]);
    Route::view('/{locale}/imprint', 'imprint')->middleware('locale')->neraStatic(['locale' => ['en', 'de']]);

    [$exit, $output] = ($this->export)();

    // A page that is not there in a language is no file and no error.
    expect($exit)->toBe(0, $output)
        ->and(($this->files)())->toEqual([
            'de/imprint/index.html' => "<body><h1>Impressum</h1>\n</body>",
            'de/info/imprint/index.html' => "<main lang=\"de\"><h1>Impressum</h1>\n</main>",
            'de/info/nur-deutsch/index.html' => "<main lang=\"de\"><h1>Deutsch</h1>\n</main>",
            'en/imprint/index.html' => "<body><h1>Imprint</h1>\n</body>",
            'en/info/index.html' => "<main lang=\"en\"><h1>Start</h1>\n</main>",
            'en/info/imprint/index.html' => "<main lang=\"en\"><h1>Imprint</h1>\n</main>",
            'en/info/legal/index/index.html' => "<main lang=\"en\"><h1>Legal</h1>\n</main>",
            'en/info/legal/terms/index.html' => "<main lang=\"en\"><h1>Terms</h1>\n</main>",
            'en/info/only-english/index.html' => "<main lang=\"en\"><h1>English</h1>\n</main>",
        ])
        ->and(app()->getLocale())->toBe('en');
});

it('takes a single value, a number and a parameter that may be missing', function () {
    Route::get('/year/{year}/{month?}', fn (int $year, ?string $month = null) => "<p>{$year} {$month}</p>")->neraStatic(['year' => 2026]);
    Route::get('/about/{locale?}', fn (?string $locale = null) => "<p>{$locale}</p>")->neraStatic(['locale' => 'de']);

    expect(($this->export)()[0])->toBe(0)
        ->and(($this->files)())->toEqual(['about/de/index.html' => '<p>de</p>', 'year/2026/index.html' => '<p>2026 </p>']);
});

it('names the route whose mark has no values for a parameter and exports the others', function () {
    Route::view('/{locale}/imprint', 'imprint')->name('imprint')->neraStatic();
    Route::get('/{a}/x', fn () => 'x')->neraStatic(['a' => [['nested']]]);
    Route::post('/send', fn () => 'x')->neraStatic();
    Route::domain('help.example')->get('/far', fn () => 'x')->neraStatic();
    Route::view('/imprint', 'imprint')->neraStatic();

    [$exit, $output] = ($this->export)();
    $output = preg_replace('/\s+/', ' ', $output);

    expect($exit)->toBe(1)
        ->and($output)->toContain('The route /{locale}/imprint (imprint): neraStatic() names no values for the parameter locale')
        ->toContain('The route /{a}/x: a value of the parameter a in neraStatic() is no text and no number')
        ->toContain('The route /send is marked with neraStatic() but is no GET route')
        ->toContain('The route /far is marked with neraStatic() but has a domain')
        ->and(array_keys(($this->files)()))->toEqualCanonicalizing(['imprint/index.html']);
});

it('refuses a page that holds the CSRF token of a session', function () {
    Route::view('/contact', 'form')->middleware('web')->neraStatic();
    Route::view('/imprint', 'imprint')->middleware('web')->neraStatic();

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', $output))->toContain('/contact is not exported: the page holds the CSRF token of a session')
        ->and(array_keys(($this->files)()))->toEqualCanonicalizing(['imprint/index.html']);
});

it('leaves no session behind, of a written page, a refused one or a missing one', function () {
    $sessions = sys_get_temp_dir().'/nera-sessions-'.bin2hex(random_bytes(4));
    mkdir($sessions);
    config(['session.driver' => 'file', 'session.files' => $sessions]);

    Route::view('/contact', 'form')->middleware('web')->neraStatic();
    Route::neraPages('/{locale}/info', layout: 'layout')->middleware(['web', 'locale'])->neraStatic(['locale' => ['en', 'de']]);

    [$exit] = ($this->export)();

    expect($exit)->toBe(1)
        ->and(array_keys(($this->files)()))->toContain('en/info/imprint/index.html', 'de/info/imprint/index.html')
        ->and(array_diff((array) scandir($sessions), ['.', '..']))->toBe([]);

    (new Filesystem)->deleteDirectory($sessions);
});

it('does not write a 404, a redirect, an error or what is no HTML', function () {
    Route::view('/gone', 'imprint')->neraStatic();
    Route::get('/moved', fn () => redirect('/imprint'))->neraStatic();
    Route::get('/broken', fn () => throw new RuntimeException('broken'))->neraStatic();
    Route::get('/down', fn () => abort(503))->neraStatic();
    Route::get('/data', fn () => ['a' => 1])->neraStatic();
    Route::get('/empty', fn () => '')->neraStatic();
    Route::get('/stream', fn () => response()->stream(fn () => print ('x'), 200, ['Content-Type' => 'text/html']))->neraStatic();
    unlink($this->site().'/pages/imprint.md');

    [$exit, $output] = ($this->export)();
    $output = preg_replace('/\s+/', ' ', $output);

    expect($exit)->toBe(1)
        ->and($output)->toContain('/gone is not exported: the app answered with 404')
        ->toContain('/moved is not exported: the app answered with 302, a redirect')
        ->toContain('/broken is not exported: the app answered with 500')
        ->toContain('/down is not exported: the app answered with 503')
        ->toContain('/data is not exported: the answer is no HTML but application/json')
        ->toContain('/empty is not exported: the answer has no body')
        ->toContain('/stream is not exported: the answer has no body')
        ->toContain('Wrote 0 pages')
        ->and(($this->files)())->toEqual([]);
});

it('renders as a guest, with the address of the app and without a query', function () {
    Route::get('/who', fn (Request $request) => '<p>'.(auth()->check() ? 'user' : 'guest').' '.$request->fullUrl().' '.url('/x').'</p>')->middleware('web')->neraStatic();
    $this->be(new User);

    expect(($this->export)()[0])->toBe(0)
        ->and(($this->files)())->toEqual(['who/index.html' => '<p>guest https://app.example/who https://app.example/x</p>']);
});

it('leaves the request of the caller as it was', function () {
    Route::view('/imprint', 'imprint')->neraStatic();
    $request = Request::create('https://caller.example/job');
    app()->instance('request', $request);
    app()->setLocale('de');

    ($this->export)();

    expect(app('request'))->toBe($request)
        ->and(request()->url())->toBe('https://caller.example/job')
        ->and(app()->getLocale())->toBe('de');
});

it('does not run in a request with a session, whose visitor it would sign out', function () {
    Route::view('/imprint', 'imprint')->neraStatic();
    $this->site(['public/nera-static/old.html' => 'old']);
    $session = app('session.store');
    $session->put('visitor', 'stays');
    app()->instance('request', tap(Request::create('/admin/export'), fn (Request $request) => $request->setLaravelSession($session)));

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', $output))->toContain('does not run in a request with a session')
        ->and(file_exists($this->folder))->toBeFalse()
        ->and($session->get('visitor'))->toBe('stays');
});

it('writes umlauts, dots and spaces of an address into the file name', function () {
    $this->site(['pages/über uns.md' => "# Über\n", 'pages/v1.2.md' => "# Version\n", 'pages/50%.md' => "# Half\n"]);
    Route::neraPages('/info', layout: 'layout')->neraStatic();

    expect(($this->export)()[0])->toBe(0)
        ->and(($this->files)())->toHaveKeys(['info/über uns/index.html', 'info/v1.2/index.html', 'info/50%/index.html'])
        ->and(($this->files)()['info/über uns/index.html'])->toContain('<h1>Über</h1>');
});

it('writes no address outside of public/nera-static/', function (string $value) {
    Route::get('/{a}', fn () => '<p>out</p>')->where('a', '.*')->neraStatic(['a' => [$value, 'fine']]);
    $before = (new Filesystem)->allFiles($this->site(), true);

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(1)
        ->and($output)->toContain('is not exported')
        ->and(($this->files)())->toEqual(['fine/index.html' => '<p>out</p>'])
        ->and(count((new Filesystem)->allFiles($this->site(), true)))->toBe(count($before) + 3);
})->with(['../out', '../../pages/out', 'a/../../out', '..', '.', '.hidden', 'a\\..\\b', "a\x00b", "a\nb", str_repeat('a', 251)]);

it('does not follow a link out of the folder', function () {
    Route::get('/a/b', fn () => '<p>page</p>')->neraStatic();
    mkdir($this->site().'/elsewhere');
    symlink($this->site().'/elsewhere', $this->folder);

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(1)
        ->and($output)->toContain('public/nera-static is a link')
        ->and(scandir($this->site().'/elsewhere'))->toBe(['.', '..'])
        ->and(is_link($this->folder))->toBeTrue();
});

it('removes the page that is gone and the file of a mark that is gone', function () {
    Route::neraPages('/info', layout: 'layout')->neraStatic();
    $this->site(['public/nera-static/left/over.html' => 'old']);
    ($this->export)();

    expect(($this->files)())->toHaveKey('info/only-english/index.html')->not->toHaveKey('left/over/index.html');

    unlink($this->site().'/pages/only-english.md');
    unlink($this->site().'/pages/legal/terms.md');
    unlink($this->site().'/pages/legal/index.md');
    ($this->export)();

    expect(array_keys(($this->files)()))->toEqualCanonicalizing(['info/index.html', 'info/imprint/index.html'])
        ->and(is_dir($this->folder.'/info/legal'))->toBeFalse();
});

it('removes the folder when no route is marked any more, and with --clear', function () {
    Route::neraPages('/info', layout: 'layout');
    $this->site(['public/nera-static/info/imprint/index.html' => 'old']);

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(0)
        ->and($output)->toContain('no route is marked')
        ->and(file_exists($this->folder))->toBeFalse();

    Route::view('/imprint', 'imprint')->neraStatic();
    ($this->export)();
    expect(($this->files)())->toHaveCount(1);

    [$exit, $output] = ($this->export)(['--clear' => true]);

    expect($exit)->toBe(0)
        ->and($output)->toContain('Removed public/nera-static/')
        ->and(file_exists($this->folder))->toBeFalse();
});

it('changes nothing without a marked route', function () {
    Route::neraPages('/info', layout: 'layout');
    Route::view('/imprint', 'imprint');
    $files = fn (): array => array_map(strval(...), (new Filesystem)->allFiles($this->site(), true));
    $before = $files();

    expect(($this->export)()[0])->toBe(0)
        ->and(file_exists($this->folder))->toBeFalse()
        ->and(array_values(array_diff($files(), $before)))->toBe([$this->site().'/storage/framework/nera-export.lock']);
});

it('leaves no outdated file when it breaks off in the middle', function () {
    $this->site(['public/nera-static/info/imprint/index.html' => 'old', 'public/nera-static/info/only-english/index.html' => 'old']);
    Route::neraPages('/info', layout: 'layout')->neraStatic();

    // As if the process died at the third page: nothing after it runs.
    $this->app->bind(Kernel::class, fn ($app) => new class($app, $app['router']) extends Illuminate\Foundation\Http\Kernel
    {
        private int $handled = 0;

        public function handle($request)
        {
            if (++$this->handled === 3) {
                throw new Error('killed');
            }

            return parent::handle($request);
        }
    });

    expect(fn () => app(Exporter::class)->run())->toThrow(Error::class, 'killed');

    // The two pages written before are new; the old ones are gone.
    expect(($this->files)())->toEqual([
        'info/index.html' => "<main lang=\"en\"><h1>Start</h1>\n</main>",
        'info/imprint/index.html' => "<main lang=\"en\"><h1>Imprint</h1>\n</main>",
    ]);
});

it('removes everything when a file cannot be written', function () {
    Route::get('/a', fn () => '<p>a</p>')->neraStatic();
    Route::get('/c', function () {
        // In the way of the folder of /c/d.
        mkdir(public_path('nera-static/c'));
        file_put_contents(public_path('nera-static/c/d'), 'no folder');

        return '<p>c</p>';
    })->neraStatic();
    Route::get('/c/d', fn () => '<p>d</p>')->neraStatic();

    [$exit, $output] = ($this->export)();

    expect($exit)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', $output))->toContain('The folder of /c/d could not be created')
        ->and(file_exists($this->folder))->toBeFalse();
});

it('survives the route cache, with its values', function () {
    Route::neraPages('/{locale}/info', layout: 'layout')->middleware('locale')->neraStatic(['locale' => ['de']]);
    Route::view('/imprint', 'imprint')->neraStatic();

    $routes = app('router')->getRoutes();

    foreach ($routes as $route) {
        $route->prepareForSerialization();
    }

    app('router')->setCompiledRoutes(unserialize(serialize($routes->compile())));

    expect(app(Exporter::class)->marked())->toHaveCount(2)
        ->and(($this->export)()[0])->toBe(0)
        ->and(array_keys(($this->files)()))->toEqualCanonicalizing(['de/info/imprint/index.html', 'de/info/nur-deutsch/index.html', 'imprint/index.html']);
});

it('returns the route, so a name and middleware can follow', function () {
    $route = Route::view('/imprint', 'imprint')->neraStatic()->name('imprint')->middleware('web');

    expect($route)->toBeInstanceOf(Illuminate\Routing\Route::class)
        ->and($route->getName())->toBe('imprint')
        ->and($route->getAction(Exporter::ACTION))->toBe([]);
});

it('shows the marked routes and the exported pages in nera:status', function () {
    $status = function (): array {
        Artisan::call('nera:status', ['--json' => true]);

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    };

    expect($status()['static'])->toBe(['routes' => 0, 'files' => 0, 'exported_at' => null]);

    Route::neraPages('/info', layout: 'layout')->neraStatic();
    Route::view('/imprint', 'imprint')->neraStatic();

    expect($status()['static'])->toBe(['routes' => 2, 'files' => 0, 'exported_at' => null])
        ->and(implode(' ', $status()['warnings']))->toContain('nothing is exported');

    $this->travelTo('2026-12-28 10:00:00');
    ($this->export)();
    touch($this->folder.'/.gitignore', now()->getTimestamp());

    expect($status()['static'])->toBe(['routes' => 2, 'files' => 6, 'exported_at' => '2026-12-28T10:00:00+00:00'])
        ->and(implode(' ', $status()['warnings']))->not->toContain('neraStatic');

    Artisan::call('nera:status');
    expect(preg_replace('/\s+/', ' ', Artisan::output()))->toContain('Static export')->toContain('2 routes, 6 pages, 2026-12-28T10:00:00+00:00');
});

it('warns in nera:status about exported pages no route is marked for', function () {
    $this->site(['public/nera-static/info/imprint/index.html' => 'old']);

    Artisan::call('nera:status', ['--json' => true]);
    $status = json_decode(Artisan::output(), true);

    expect(implode(' ', $status['warnings']))->toContain('public/nera-static/ exists, but no route is marked')
        ->and($status['static'])->toBe(['routes' => 0, 'files' => 1, 'exported_at' => null]);
});

describe('in the live way', function () {
    beforeEach(function () {
        $this->live();
        Event::fake([ContentSyncFailed::class]);
        Http::preventStrayRequests();

        $this->host = new FakeHost;
        $this->host->commit(['pages/imprint.md' => "# Imprint, fetched\n", 'pages/terms.md' => "# Terms, fetched\n"]);
    });

    it('exports the fetched state after the switch, and anew after every further one', function () {
        Route::neraPages('/info', layout: 'layout')->neraStatic();

        $this->artisan('nera:sync')->assertExitCode(0);

        expect(($this->files)())->toEqual([
            'info/imprint/index.html' => "<main lang=\"en\"><h1>Imprint, fetched</h1>\n</main>",
            'info/terms/index.html' => "<main lang=\"en\"><h1>Terms, fetched</h1>\n</main>",
        ]);

        $this->host->commit(['pages/imprint.md' => "# Imprint, changed\n", 'pages/new.md' => "# New\n"]);
        $this->artisan('nera:sync')->assertExitCode(0);

        expect(($this->files)())->toEqual([
            'info/imprint/index.html' => "<main lang=\"en\"><h1>Imprint, changed</h1>\n</main>",
            'info/new/index.html' => "<main lang=\"en\"><h1>New</h1>\n</main>",
        ]);
    });

    it('has the new files in place when ContentUpdated is fired', function () {
        Route::neraPages('/info', layout: 'layout')->neraStatic();
        $seen = null;
        Event::listen(ContentUpdated::class, function () use (&$seen) {
            $seen = ($this->files)();
        });

        $this->artisan('nera:sync')->assertExitCode(0);

        expect($seen)->toHaveCount(2);
    });

    it('exports over the webhook too', function () {
        Route::neraPages('/info', layout: 'layout')->neraStatic();
        $body = json_encode([
            'ref' => 'refs/heads/content',
            'after' => $this->host->head,
            'deleted' => false,
            'forced' => false,
            'repository' => ['full_name' => FakeHost::REPOSITORY],
            'commits' => [['added' => [], 'modified' => ['pages/imprint.md'], 'removed' => []]],
        ]);

        $this->call('POST', '/nera/webhook', server: $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json',
            'X-GitHub-Event' => 'push',
            'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, 'hook-secret'),
        ]), content: $body)->assertSuccessful();

        expect(array_keys(($this->files)()))->toEqualCanonicalizing(['info/imprint/index.html', 'info/terms/index.html']);
    });

    it('does nothing without a marked route', function () {
        Route::neraPages('/info', layout: 'layout');

        $this->artisan('nera:sync')->assertExitCode(0);

        expect(file_exists($this->folder))->toBeFalse()
            ->and(file_exists($this->site().'/storage/framework/nera-export.lock'))->toBeFalse();
    });

    it('removes the files of a mark that is gone at the next switch', function () {
        $this->site(['public/nera-static/info/imprint/index.html' => 'old']);

        $this->artisan('nera:sync')->assertExitCode(0);

        expect(file_exists($this->folder))->toBeFalse();
    });

    it('keeps the new state and leaves no file when the export fails', function () {
        $block = false;
        Route::get('/a-first', function () use (&$block) {
            // In the way of the folder of /info/imprint.
            if ($block) {
                file_put_contents(public_path('nera-static/info'), 'no folder');
            }

            return '<p>first</p>';
        })->neraStatic();
        Route::neraPages('/info', layout: 'layout')->neraStatic();
        $updated = 0;
        Event::listen(ContentUpdated::class, function () use (&$updated) {
            $updated++;
        });

        $this->artisan('nera:sync')->assertExitCode(0);
        expect(($this->files)())->toHaveCount(3);

        $block = true;
        Log::spy();
        $commit = $this->host->commit(['pages/imprint.md' => "# Imprint, changed\n"]);
        $this->artisan('nera:sync')->assertExitCode(0);

        expect(file_exists($this->folder))->toBeFalse()
            ->and(json_decode(file_get_contents($this->site().'/storage/disk/nera/active.json'), true)['commit'])->toBe($commit)
            ->and($updated)->toBe(2);
        $this->get('/info/imprint')->assertOk()->assertSee('Imprint, changed');
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'the static export failed, so its folder was removed'));
        Event::assertNotDispatched(ContentSyncFailed::class);
    });

    it('logs a page that could not be exported and keeps the others', function () {
        Route::neraPages('/info', layout: 'layout')->neraStatic();
        Route::get('/moved', fn () => redirect('/'))->neraStatic();
        Log::spy();

        $this->artisan('nera:sync')->assertExitCode(0);

        expect(($this->files)())->toHaveCount(2);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, '/moved is not exported: the app answered with 302'));
    });
});
