<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use NeraStatic\LaravelContent\Events\ContentUpdated;
use NeraStatic\LaravelContent\Exceptions\PageNotFound;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Nera as Package;
use NeraStatic\LaravelContent\Page;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;

/*
 * Stacks: Markdown files with `type: stack`, shown in a view of the app.
 */

/**
 * A stack file.
 */
function stack(string $frontmatter, string $body = "Text\n"): string
{
    return "---\ntype: stack\n{$frontmatter}\n---\n{$body}";
}

beforeEach(function () {
    config(['cache.default' => 'array']);

    $site = $this->site([
        'config/app.yaml' => "lang: en\ncontent: {}\n",
        'pages/imprint.md' => "# Imprint\n",
        'pages/stacks/hours.md' => stack('title: Opening hours', "Mon to Fri\n"),
        'pages/stacks/note.md' => stack("slug: My Note\ntitle: Other", "A note\n"),
        'pages/features/a.md' => stack("stack_group: features\ntitle: No order"),
        'pages/features/b.md' => stack("stack_group: features\nstack_order: 10\ntitle: Ten"),
        'pages/features/c.md' => stack("stack_group: features\nstack_order: 2\ntitle: Two\nslug: two"),
        'pages/features/d.md' => stack("stack_group: features\nstack_order: 2\ntitle: Two again"),
        'pages/features/e.md' => stack("stack_group: features\nstack_order: -0.5\ntitle: First"),
        'pages/features/f.md' => stack("stack_group: features\nstack_order: \"1\"\ntitle: Text is no order"),
        'pages/de/stacks/hours.md' => stack("lang: de\nslug: opening_hours", "Mo bis Fr\n"),
        'pages/de/features/x.md' => stack("lang: de\nstack_group: features\ntitle: Eins"),
        'views/layout.blade.php' => '<main>{!! $page->html() !!}</main>',
        'views/home.blade.php' => '<aside><x-nera::stack name="opening_hours" /></aside>',
        'public/index.php' => '',
    ]);

    View::addLocation($site.'/views');

    $this->titles = fn (string $group, ?string $locale = null): array => array_map(fn (Page $stack) => $stack->meta('title'), Nera::stacks($group, $locale));
    $this->status = function (): array {
        Artisan::call('nera:status', ['--json' => true]);

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    };
});

it('shows a stack in the current language and in a given one, without an element around it', function () {
    expect(Blade::render('<b><x-nera::stack name="opening_hours" /></b>'))->toBe("<b><p>Mon to Fri</p>\n</b>")
        ->and(Blade::render('<x-nera::stack name="opening_hours" locale="de" />'))->toBe("<p>Mo bis Fr</p>\n")
        ->and(Nera::stack('opening_hours')->html())->toBe("<p>Mon to Fri</p>\n");

    app()->setLocale('de');

    expect(Blade::render('<x-nera::stack name="opening_hours" />'))->toBe("<p>Mo bis Fr</p>\n");

    $stack = Nera::stack('opening_hours');

    expect([$stack->name, $stack->locale, $stack->path])->toBe(['stacks/hours', 'de', 'pages/de/stacks/hours.md']);
});

it('takes the slug as written, else the title in lower case with underscores', function (string $frontmatter, ?string $key) {
    $this->site(['pages/one.md' => stack($frontmatter, "One\n")]);

    $entry = collect(app(Package::class)->index(null)['stacks'])->firstWhere('name', 'one');

    expect($entry['key'])->toBe($key);

    if ($key !== null) {
        expect(Nera::stack($key)->html())->toBe("<p>One</p>\n");
    }
})->with([
    'slug' => ["slug: Key As Written\ntitle: T", 'Key As Written'],
    'slug that is a number' => ['slug: 2024', '2024'],
    'empty slug' => ["slug: ''\ntitle: My Title", 'my_title'],
    'punctuation and umlauts stay' => ['title: "ÖFFNUNG: Big! Block"', 'öffnung:_big!_block'],
    'two spaces' => ['title: "a  b"', 'a__b'],
    'a number' => ['title: 2024', '2024'],
    'a zero as text' => ['title: "0"', '0'],
    'a truth value' => ['title: true', 'true'],
    'a date' => ['title: 2024-05-01', null],
    'a list' => ['slug: [a]', null],
    'nothing' => ['description: x', null],
    'in a group without slug' => ["stack_group: g\ntitle: Alone", null],
    'in a group with slug' => ["stack_group: g\nslug: alone", 'alone'],
]);

it('orders a group by stack_order, then those without one, ties by their file', function () {
    expect(($this->titles)('features'))->toBe(['First', 'Two', 'Two again', 'Ten', 'No order', 'Text is no order'])
        ->and(($this->titles)('features', 'de'))->toBe(['Eins'])
        ->and(Nera::stack('two')->meta('title'))->toBe('Two')
        ->and(Nera::stack('ten'))->toBeNull();

    $html = Blade::render('@foreach (Nera::stacks("features", "de") as $f)<h2>{{ $f->meta("title") }}</h2>{!! $f->html() !!}@endforeach');

    expect($html)->toBe("<h2>Eins</h2><p>Text</p>\n");
});

it('gives an empty list for a group that is not there, also in a language', function () {
    expect(Nera::stacks('missing'))->toBe([])->and(Nera::stacks('features', 'fr'))->toBe([]);
});

it('leaves the place of a missing stack empty and names it in the log', function () {
    Log::spy();
    Route::view('/home', 'home');
    app()->setLocale('fr');

    // No fallback to the default language either.
    $this->get('/home')->assertOk()->assertContent('<aside></aside>');

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'a stack is missing') && $context === ['stack' => 'opening_hours', 'locale' => 'fr']);
});

it('returns null for a missing stack in PHP and logs nothing', function () {
    Log::spy();

    expect(Nera::stack('missing'))->toBeNull()
        ->and(Nera::stack('stacks/hours'))->toBeNull()
        ->and(Nera::stack('opening_hours', '../de'))->toBeNull();

    Log::shouldNotHaveReceived('warning');
});

it('lets the later file win when two have the same key, per language', function () {
    $this->site(['pages/stacks/z.md' => stack('slug: opening_hours', "Later\n")]);

    expect(Nera::stack('opening_hours')->html())->toBe("<p>Later</p>\n")
        ->and(Nera::stack('opening_hours', 'de')->html())->toBe("<p>Mo bis Fr</p>\n");
});

it('is no page: not for Nera::page(), Nera::has(), the content component, the route or the export', function () {
    Route::neraPages('/info', layout: 'layout')->neraStatic();
    Route::view('/home', 'home')->neraStatic();

    expect(Nera::has('stacks/hours'))->toBeFalse()
        ->and(fn () => Nera::page('stacks/hours'))->toThrow(PageNotFound::class);

    $this->get('/info/stacks/hours')->assertNotFound();
    $this->get('/info/imprint')->assertOk();

    Artisan::call('nera:export', ['-v' => true]);

    expect(file_exists(public_path('nera-static/info/imprint/index.html')))->toBeTrue()
        ->and(file_exists(public_path('nera-static/info/stacks')))->toBeFalse()
        ->and(file_exists(public_path('nera-static/info/features')))->toBeFalse()
        // A page of the app that shows a stack is exported with it.
        ->and(file_get_contents(public_path('nera-static/home/index.html')))->toBe("<aside><p>Mon to Fri</p>\n</aside>");
});

it('is a page with any other type', function (string $type) {
    $this->site(['pages/post.md' => "---\ntype: {$type}\ntitle: Post\n---\n# Post\n"]);

    expect(Nera::has('post'))->toBeTrue()->and(Nera::stack('post'))->toBeNull();
})->with(['Stack', 'post', '[stack]']);

it('treats raw HTML, Blade and images as in a page', function () {
    $body = (string) file_get_contents(__DIR__.'/../fixtures/markdown/blade-and-templates.md')."\n<script>alert(1)</script>\n\n![P](/p.png)\n";
    $this->site(['pages/raw.md' => $body, 'pages/raw-stack.md' => stack('slug: raw', $body), 'assets/p.png' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')]);

    $html = Blade::render('<x-nera::stack name="raw" />');

    expect($html)->toBe(Nera::page('raw')->html())
        ->and($html)->toContain('{{ config(')->toContain('src="/nera-assets/p.png"')
        ->and($html)->not->toContain('<script');
});

it('ignores a layout the file names', function () {
    $this->site(['pages/one.md' => stack("slug: one\nstack_layout: views/home.blade.php", "One\n")]);

    expect(Nera::stack('one')->html())->toBe("<p>One</p>\n");
});

it('reads the folder once and again when a file changed, came or went', function (mixed $store) {
    config(['nera.cache' => $store]);
    $site = $this->site();

    expect(Nera::stack('opening_hours'))->not->toBeNull();

    // Unreadable content under the same time and size: nobody looks at it.
    $file = $site.'/pages/stacks/note.md';
    $time = filemtime($file);
    file_put_contents($file, str_replace('My Note', 'My Nope', file_get_contents($file)));
    touch($file, $time);
    clearstatcache();

    expect(Nera::stack('My Nope'))->toBeNull();

    touch($file, $time + 1);
    clearstatcache();

    expect(Nera::stack('My Nope'))->not->toBeNull();

    $this->site(['pages/new.md' => stack('slug: new')]);
    expect(Nera::stack('new'))->not->toBeNull();

    unlink($site.'/pages/new.md');
    clearstatcache();
    expect(Nera::stack('new'))->toBeNull();
})->with(['with a cache' => [null], 'without a cache' => [false]]);

it('counts stacks apart from pages in nera:status', function () {
    $status = ($this->status)();

    expect($status['pages'])->toBe(['en' => 1])->and($status['stacks'])->toBe(['de' => 2, 'en' => 8]);

    Artisan::call('nera:status');

    expect(Artisan::output())->toMatch('/Stacks \.+ de: 2, en: 8/');
});

it('names in nera:status what is wrong with a stack', function (array $files, ?string $warning) {
    unlink($this->site().'/pages/features/f.md');
    $before = ($this->status)()['warnings'];
    $this->site($files);

    $new = array_values(array_diff(($this->status)()['warnings'], $before));

    expect($new)->toHaveCount($warning === null ? 0 : 1)->and($new[0] ?? null)->toBe($warning);
})->with([
    'a key twice' => [
        ['pages/stacks/z.md' => stack('slug: opening_hours')],
        'pages/stacks/z.md: has the stack key `opening_hours` in `en` like pages/stacks/hours.md, which it replaces. A `slug` of its own keeps both',
    ],
    'a key once per language' => [['pages/fr/z.md' => stack("lang: fr\nslug: opening_hours")], null],
    'no key and no group' => [['pages/z.md' => stack('title: 2024-05-01')], 'pages/z.md: it is a stack without a `slug`, a `title` or a `stack_group` that is text, so nothing can show it'],
    'a group that is no text' => [['pages/z.md' => stack("slug: z\nstack_group: [a]")], 'pages/z.md: its `stack_group` is no text, so it belongs to no group'],
    'an order that is no number' => [['pages/z.md' => stack("stack_group: a\nstack_order: .inf")], 'pages/z.md: its `stack_order` is no number, so it comes after those that have one'],
    'no lang in a language folder' => [['pages/de/z.md' => stack('slug: z')], 'pages/de/z.md: lies in the folder of a language but does not say `lang: de`, so it is no stack of `de`'],
]);

describe('in the live way', function () {
    beforeEach(function () {
        $this->live();
        $this->events = [];
        Event::listen(function (ContentUpdated $event) {
            $this->events[] = $event;
        });

        $this->host = new FakeHost;
        $this->files = [
            'pages/imprint.md' => "# Imprint\n",
            'pages/hours.md' => stack('slug: opening_hours', "Fetched\n"),
            'pages/de/one.md' => stack("lang: de\nstack_group: features\nstack_order: 1.5\ntitle: Eins"),
            'pages/de/two.md' => stack("lang: de\nstack_group: features\nstack_order: 1\ntitle: Zwei"),
        ];
        $this->first = $this->host->commit($this->files);
        $this->artisan('nera:sync')->assertExitCode(0);
    });

    it('shows the stacks of the fetched state, and the new text after a switch, on an exported page too', function () {
        Route::view('/home', 'home')->neraStatic();
        $exported = fn (): string => file_get_contents(public_path('nera-static/home/index.html'));
        Artisan::call('nera:export');

        expect($exported())->toBe("<aside><p>Fetched</p>\n</aside>")
            ->and(($this->titles)('features', 'de'))->toBe(['Zwei', 'Eins'])
            // The release has it, the fetched state does not.
            ->and(Nera::stack('My Note'))->toBeNull()
            ->and(Nera::has('hours'))->toBeFalse();

        $this->host->commit(['pages/hours.md' => stack('slug: opening_hours', "Changed\n")] + $this->files);
        $this->artisan('nera:sync')->assertExitCode(0);

        expect($exported())->toBe("<aside><p>Changed</p>\n</aside>");
        $this->get('/home')->assertOk()->assertContent("<aside><p>Changed</p>\n</aside>");
    });

    it('names changed stacks in ContentUpdated->stacks, never in pages', function () {
        $first = $this->events[0];

        expect($first->pages)->toBe([['name' => 'imprint', 'locale' => 'en', 'change' => 'added']])
            ->and($first->stacks)->toHaveCount(3);

        $files = [
            'pages/hours.md' => stack('slug: hours', "Renamed key\n"),
            'pages/imprint.md' => stack('slug: imprint', "Now a stack\n"),
        ] + $this->files;
        unset($files['pages/de/one.md']);
        $this->host->commit($files);
        $this->artisan('nera:sync')->assertExitCode(0);

        expect($this->events[1]->pages)->toBe([['name' => 'imprint', 'locale' => 'en', 'change' => 'removed']])
            ->and($this->events[1]->stacks)->toEqualCanonicalizing([
                ['name' => 'hours', 'locale' => 'en', 'key' => 'hours', 'group' => null, 'change' => 'modified'],
                ['name' => 'imprint', 'locale' => 'en', 'key' => 'imprint', 'group' => null, 'change' => 'added'],
                ['name' => 'one', 'locale' => 'de', 'key' => null, 'group' => 'features', 'change' => 'removed'],
            ]);
    });

    it('counts the stacks of the fetched state in nera:status', function () {
        expect(($this->status)()['stacks'])->toBe(['de' => 2, 'en' => 1]);
    });

    describe('with a state a version before 1.5.0 fetched', function () {
        beforeEach(function () {
            $file = "nera/{$this->first}/manifest.json";
            $manifest = json_decode(Storage::disk('nera')->get($file), true);
            unset($manifest['stacks']);
            array_push($manifest['list'], ['name' => 'hours', 'locale' => 'en'], ['name' => 'one', 'locale' => 'de'], ['name' => 'two', 'locale' => 'de']);
            Storage::disk('nera')->put($file, json_encode($manifest));
            app()->forgetInstance(Package::class);
            Nera::clearResolvedInstances();
        });

        it('finds its stacks, and keeps them out of the pages', function () {
            expect(Nera::stack('opening_hours')->html())->toBe("<p>Fetched</p>\n")
                ->and(($this->titles)('features', 'de'))->toBe(['Zwei', 'Eins'])
                ->and(app(Package::class)->pages())->toBe([['name' => 'imprint', 'locale' => 'en']]);
        });

        it('reports no page as removed at the next switch', function () {
            $this->host->commit(['pages/imprint.md' => "# Changed\n"] + $this->files);
            $this->artisan('nera:sync')->assertExitCode(0);

            expect(end($this->events)->pages)->toBe([['name' => 'imprint', 'locale' => 'en', 'change' => 'modified']])
                ->and(end($this->events)->stacks)->toBe([]);
        });

        it('remembers nothing when the disk does not give every file', function () {
            $file = "nera/{$this->first}/pages/hours.md";
            $content = Storage::disk('nera')->get($file);
            Storage::disk('nera')->delete($file);

            expect(Nera::stack('opening_hours'))->toBeNull()
                ->and(implode(' ', ($this->status)()['errors']))->toContain('does not give every file');

            Storage::disk('nera')->put($file, $content);

            expect(Nera::stack('opening_hours'))->not->toBeNull();
        });
    });
});
