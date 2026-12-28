<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Events\ContentUpdated;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Tests\Support\Bytes;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;

/*
 * ContentUpdated and ContentSyncFailed.
 */

beforeEach(function () {
    $this->site(['config/app.yaml' => "lang: en\n"]);
    $this->live();

    // Real listeners, as an app has them: what they see is what is live.
    $this->events = [];
    $this->failed = [];
    $this->seen = [];
    Event::listen(function (ContentUpdated $event) {
        $this->events[] = $event;
        $this->seen[] = [json_decode(Storage::disk('nera')->get('nera/active.json'), true)['commit'], Nera::page('imprint')->html()];
    });
    Event::listen(function (ContentSyncFailed $event) {
        $this->failed[] = $event;
    });

    $this->host = new FakeHost;
    $this->files = [
        'pages/imprint.md' => "# Imprint\n",
        'pages/legal/terms.md' => "# Terms\n",
        'pages/de/imprint.md' => "---\nlang: de\n---\n# Impressum\n",
        'pages/de/notes.md' => "# In a language folder without its lang\n",
        'pages/fr/elsewhere.md' => "---\nlang: de\n---\n# Never shown\n",
        'assets/a.png' => Bytes::PNG.'a',
        'assets/b.pdf' => Bytes::PDF.'b',
    ];
    $this->first = $this->host->commit($this->files);
    $this->updated = fn (): ContentUpdated => end($this->events);
});

it('names every page as added on the first sync', function () {
    $this->artisan('nera:sync')->assertExitCode(0);

    $event = ($this->updated)();

    expect($event->commit)->toBe($this->first)
        ->and($event->previousCommit)->toBeNull()
        ->and($event->pages)->toEqualCanonicalizing([
            ['name' => 'imprint', 'locale' => 'en', 'change' => 'added'],
            ['name' => 'legal/terms', 'locale' => 'en', 'change' => 'added'],
            ['name' => 'de/notes', 'locale' => 'en', 'change' => 'added'],
            ['name' => 'imprint', 'locale' => 'de', 'change' => 'added'],
        ])
        ->and($event->assets)->toEqualCanonicalizing([
            ['path' => 'a.png', 'change' => 'added'],
            ['path' => 'b.pdf', 'change' => 'added'],
        ]);
});

it('fires ContentUpdated after a switch with the commit, the previous commit, the changed pages and assets', function () {
    $this->artisan('nera:sync')->assertExitCode(0);

    $files = [
        'pages/imprint.md' => "# Imprint, changed\n",
        'pages/new.md' => "# New\n",
        // Now a page of `de`, no longer one of `en`.
        'pages/de/notes.md' => "---\nlang: de\n---\n# Notizen\n",
        'assets/a.png' => Bytes::PNG.'changed',
        'assets/c.jpg' => Bytes::JPEG.'c',
    ] + $this->files;
    unset($files['pages/legal/terms.md'], $files['assets/b.pdf']);
    $second = $this->host->commit($files);

    $this->artisan('nera:sync')->assertExitCode(0);

    $event = ($this->updated)();

    expect($event->commit)->toBe($second)
        ->and($event->previousCommit)->toBe($this->first)
        ->and($event->pages)->toEqualCanonicalizing([
            ['name' => 'imprint', 'locale' => 'en', 'change' => 'modified'],
            ['name' => 'new', 'locale' => 'en', 'change' => 'added'],
            ['name' => 'notes', 'locale' => 'de', 'change' => 'added'],
            ['name' => 'legal/terms', 'locale' => 'en', 'change' => 'removed'],
            ['name' => 'de/notes', 'locale' => 'en', 'change' => 'removed'],
        ])
        ->and($event->assets)->toEqualCanonicalizing([
            ['path' => 'a.png', 'change' => 'modified'],
            ['path' => 'c.jpg', 'change' => 'added'],
            ['path' => 'b.pdf', 'change' => 'removed'],
        ])
        // The event comes after the switch: a listener reads the new state.
        ->and(end($this->seen))->toBe([$second, "<h1>Imprint, changed</h1>\n"])
        ->and($this->failed)->toBe([]);
});

it('fires ContentSyncFailed with the reason, the commit and the commit that stays active', function () {
    $this->artisan('nera:sync')->assertExitCode(0);
    $second = $this->host->commit(['pages/imprint.md' => "# Changed\n"]);
    $this->host->broken = [FakeHost::blob("# Changed\n")];

    $this->artisan('nera:sync')->assertExitCode(1);

    expect($this->failed)->toHaveCount(1)
        ->and($this->failed[0]->reason)->toBe('host')
        ->and($this->failed[0]->message)->toContain('HTTP 500')->not->toContain(FakeHost::TOKEN)
        ->and($this->failed[0]->commit)->toBe($second)
        ->and($this->failed[0]->activeCommit)->toBe($this->first)
        ->and($this->events)->toHaveCount(1);
});

it('fires neither event when the source is the release', function () {
    config(['nera.source' => 'release']);

    $this->artisan('nera:sync')->assertExitCode(0);

    expect($this->events)->toBe([])->and($this->failed)->toBe([]);
});
