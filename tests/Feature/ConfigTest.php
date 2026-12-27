<?php

use Illuminate\Support\Facades\Http;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Facades\Nera;

/*
 * config/nera.php: every key and its default. Sessions 3 and 8 add what the other keys do.
 */

it('ships every key of the contract with its default', function () {
    expect(config('nera'))->toBe([
        'source' => 'release',
        'host' => null,
        'repository' => null,
        'branch' => 'content',
        'token' => null,
        'webhook_secret' => null,
        'disk' => 'local',
        'cache' => null,
        'html' => [],
        'guard' => ['authors' => []],
        'report' => ['url' => null, 'secret' => null],
    ]);
});

it('refuses a source that is neither release nor branch', function (mixed $source) {
    $this->site(['pages/imprint.md' => "# Imprint\n"]);
    config(['nera.source' => $source]);

    expect(fn () => Nera::page('imprint'))->toThrow(InvalidConfiguration::class, 'config/nera.php, key `source`');
})->with(['another word' => ['live'], 'upper case' => ['Release'], 'nothing' => [null], 'empty' => ['']]);

it('reads from the release in tests, whatever source says, and fetches nothing', function () {
    $this->site(['pages/imprint.md' => "# Imprint\n"]);
    config(['nera.source' => 'branch', 'nera.host' => 'github', 'nera.repository' => 'owner/name', 'nera.token' => 'token']);
    Http::fake();

    expect(Nera::page('imprint')->html())->toBe("<h1>Imprint</h1>\n");

    Http::assertNothingSent();
});
