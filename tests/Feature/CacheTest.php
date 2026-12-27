<?php

use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use NeraStatic\LaravelContent\Facades\Nera;

/*
 * The render cache.
 */

beforeEach(function () {
    config(['cache.default' => 'array', 'cache.stores.second' => ['driver' => 'array']]);

    $this->site(['pages/imprint.md' => "# Imprint\n"]);

    // Every entry of the default store, written while the page renders.
    $this->written = [];
    Cache::store()->getStore();
    Event::listen(function (KeyWritten $event) {
        $this->written[] = $event->storeName.':'.$event->key;
    });
});

it('renders a page once and serves it from the cache afterwards', function () {
    expect(Nera::page('imprint')->html())->toBe("<h1>Imprint</h1>\n")
        ->and($this->written)->toHaveCount(1);

    $key = substr($this->written[0], strlen('array:'));
    Cache::put($key, 'from the cache', 60);

    expect(Nera::page('imprint')->html())->toBe('from the cache');
});

it('keeps a page for 30 days', function () {
    Event::listen(function (KeyWritten $event) {
        $this->seconds = $event->seconds;
    });

    Nera::page('imprint')->html();

    expect($this->seconds)->toBe(30 * 24 * 60 * 60);
});

it('renders again when the file changed', function () {
    $site = $this->site();

    Nera::page('imprint')->html();

    // The same size a second later: only the time of the change differs.
    file_put_contents($site.'/pages/imprint.md', "# Changed\n");
    touch($site.'/pages/imprint.md', time() + 1);
    clearstatcache();

    expect(Nera::page('imprint')->html())->toBe("<h1>Changed</h1>\n");

    // The same time, another size.
    $time = filemtime($site.'/pages/imprint.md');
    file_put_contents($site.'/pages/imprint.md', "# Changed again\n");
    touch($site.'/pages/imprint.md', $time);
    clearstatcache();

    expect(Nera::page('imprint')->html())->toBe("<h1>Changed again</h1>\n")
        ->and($this->written)->toHaveCount(3);
});

it('renders again when the html list changed', function () {
    $this->site(['pages/imprint.md' => "Text <span class=\"note\">raw</span>\n"]);

    expect(Nera::page('imprint')->html())->toBe("<p>Text raw</p>\n");

    config(['nera.html' => ['span']]);

    expect(Nera::page('imprint')->html())->toContain('<span class="note">raw</span>');

    // A name that does not count and another order are the same list.
    config(['nera.html' => ['script', 'span']]);
    Nera::page('imprint')->html();

    expect($this->written)->toHaveCount(2);
});

it('uses the store named in nera.cache', function () {
    config(['nera.cache' => 'second']);

    Nera::page('imprint')->html();

    expect($this->written)->toHaveCount(1)
        ->and($this->written[0])->toStartWith('second:nera:page:');
});

it('caches nothing when nera.cache is false', function () {
    config(['nera.cache' => false]);

    expect(Nera::page('imprint')->html())->toBe("<h1>Imprint</h1>\n")
        ->and($this->written)->toBe([]);
});
