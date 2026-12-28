<?php

use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Events\ContentUpdated;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Live\Sync;
use NeraStatic\LaravelContent\Nera as Package;
use NeraStatic\LaravelContent\Tests\Support\Bytes;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;

/*
 * The live way: nera:sync and the active state.
 */

/**
 * A PNG of a size: the header is all that is read of it.
 */
function picture(int $width, int $height): string
{
    return "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNC5', $width, $height, 8, 2, 0, 0, 0).pack('N', 0);
}

/**
 * An image of some hundred bytes.
 */
function large(): string
{
    return picture(2, 2).str_repeat('0', 200);
}

beforeEach(function () {
    // The release holds an older text than the content branch.
    $this->site([
        'config/app.yaml' => "lang: en\ncontent:\n    pages: docs/pages\n    assets: docs/assets\n",
        'docs/pages/imprint.md' => "# From the release\n",
    ]);
    $this->live();
    Event::fake([ContentUpdated::class, ContentSyncFailed::class]);

    $this->host = new FakeHost;
    $this->files = [
        'docs/pages/imprint.md' => "# Imprint\n\n![Photo](/img/photo.png)\n",
        'docs/pages/de/imprint.md' => "---\nlang: de\n---\n# Impressum\n",
        'docs/assets/img/photo.png' => picture(1600, 900),
        'docs/assets/terms.pdf' => '%PDF-1.4',
        'routes/web.php' => '<?php // code never leaves the repository',
        'config/app.yaml' => "lang: en\n",
    ];
    $this->first = $this->host->commit($this->files);
    $this->disk = Storage::disk('nera');
    $this->active = fn (): ?string => json_decode((string) $this->disk->get('nera/active.json'), true)['commit'] ?? null;
});

it('fetches the content folder and the asset folder at the commit and stores them on the disk', function () {
    $this->artisan('nera:sync')->assertExitCode(0);

    expect($this->disk->allFiles('nera'))->toEqualCanonicalizing([
        'nera/active.json',
        "nera/{$this->first}/manifest.json",
        "nera/{$this->first}/pages/imprint.md",
        "nera/{$this->first}/pages/de/imprint.md",
        "nera/{$this->first}/assets/img/photo.png",
        "nera/{$this->first}/assets/terms.pdf",
    ])
        ->and($this->disk->get("nera/{$this->first}/pages/de/imprint.md"))->toBe($this->files['docs/pages/de/imprint.md'])
        ->and(json_decode($this->disk->get('nera/active.json'), true))->toMatchArray(['commit' => $this->first, 'previous' => null])
        ->and(Nera::page('imprint')->html())->toBe("<h1>Imprint</h1>\n<p><img src=\"/nera-assets/img/photo.png\" alt=\"Photo\" width=\"1600\" height=\"900\" loading=\"lazy\"></p>\n")
        ->and(Nera::page('imprint', 'de')->html())->toBe("<h1>Impressum</h1>\n")
        ->and(Nera::page('imprint')->path)->toBe('docs/pages/imprint.md');
});

it('fetches from GitLab over more than one page of the listing', function () {
    config(['nera.host' => 'gitlab']);
    $this->host = new FakeHost('gitlab');
    $commit = $this->host->commit($this->files + ['docs/pages/a.md' => "# A\n", 'docs/pages/b.md' => "# B\n", 'docs/pages/legal/terms.md' => "# Terms\n"]);

    $this->artisan('nera:sync')->assertExitCode(0);

    expect(($this->active)())->toBe($commit)
        ->and($this->disk->allFiles("nera/{$commit}/pages"))->toHaveCount(5)
        ->and($this->disk->allFiles("nera/{$commit}/assets"))->toHaveCount(2)
        ->and(Nera::page('legal/terms')->html())->toBe("<h1>Terms</h1>\n");
});

it('stores only Markdown from the content folder and allowed file types from the asset folder', function () {
    $this->host->modes = ['docs/pages/link.md' => '120000', 'docs/assets/link.png' => '120000', 'docs/assets/module.png' => '160000'];
    $commit = $this->host->commit($this->files + [
        'docs/pages/notes.txt' => 'no page',
        'docs/pages/page.MD' => 'no page',
        'docs/pages/.draft.md' => 'no page',
        'docs/pages/.hidden/a.md' => 'no page',
        'docs/pages/link.md' => '../../.env',
        'docs/assets/logo.svg' => '<svg/>',
        'docs/assets/page.html' => '<script></script>',
        'docs/assets/.htaccess' => 'x',
        'docs/assets/link.png' => '../../.env',
        'docs/assets/module.png' => 'x',
        'docs/assets/PHOTO.JPG' => Bytes::JPEG,
        'docs/assets/script.jpg' => '<?php echo "no picture";',
        'docs/assets/page.png' => '<!doctype html><script></script>',
        'docs/assets/team.php.jpg' => Bytes::JPEG,
    ]);

    $this->artisan('nera:sync')->assertExitCode(0);

    expect($this->disk->allFiles("nera/{$commit}"))->toEqualCanonicalizing([
        "nera/{$commit}/manifest.json",
        "nera/{$commit}/pages/imprint.md",
        "nera/{$commit}/pages/de/imprint.md",
        "nera/{$commit}/assets/img/photo.png",
        "nera/{$commit}/assets/terms.pdf",
        "nera/{$commit}/assets/PHOTO.JPG",
    ]);
});

it('switches only when everything is there and clears the render cache', function () {
    $this->artisan('nera:sync')->assertExitCode(0);
    Nera::page('imprint')->html();

    $written = array_keys((fn () => $this->storage)->call(Cache::store()->getStore()));
    $rendered = array_values(array_filter($written, fn (string $key): bool => str_contains($key, 'nera:page:')));
    expect($rendered)->toHaveCount(1);

    // While the second commit is fetched, the first one stays what is live.
    $seen = [];
    $this->host->commit(['docs/pages/imprint.md' => "# Changed\n"] + $this->files);
    Event::listen(ResponseReceived::class, function () use (&$seen) {
        $seen[] = ($this->active)();
    });

    $this->artisan('nera:sync')->assertExitCode(0);

    expect(array_unique($seen))->toBe([$this->first])
        ->and(($this->active)())->toBe($this->host->head)
        ->and(Cache::has($rendered[0]))->toBeFalse()
        ->and(Nera::page('imprint')->html())->toBe("<h1>Changed</h1>\n");
});

it('fetches only what changed since the active state', function () {
    $this->artisan('nera:sync')->assertExitCode(0);
    $before = $this->host->downloads();

    $this->host->commit(['docs/pages/imprint.md' => "# Changed\n", 'docs/pages/new.md' => "# New\n"] + $this->files);
    $this->artisan('nera:sync')->assertExitCode(0);

    expect($before)->toBe(4)
        ->and($this->host->downloads() - $before)->toBe(2)
        ->and(Nera::page('imprint', 'de')->html())->toBe("<h1>Impressum</h1>\n");
});

it('keeps the three newest states and removes the older ones', function () {
    $commits = [$this->first];
    $this->artisan('nera:sync')->assertExitCode(0);

    foreach ([1, 2, 3] as $number) {
        $this->travel(1)->minutes();
        $commits[] = $this->host->commit(['docs/pages/imprint.md' => "# {$number}\n"] + $this->files);
        $this->artisan('nera:sync')->assertExitCode(0);
    }

    expect(array_map(basename(...), $this->disk->directories('nera')))->toEqualCanonicalizing(array_slice($commits, 1))
        ->and(json_decode($this->disk->get('nera/active.json'), true))->toMatchArray(['commit' => $commits[3], 'previous' => $commits[2]]);
});

it('keeps the old state when something fails', function (Closure $break, string $reason, bool $named = true) {
    $this->artisan('nera:sync')->assertExitCode(0);
    $this->host->commit(['docs/pages/imprint.md' => "# Changed\n", 'docs/assets/big.png' => large()] + $this->files);
    $break($this);

    $this->artisan('nera:sync')->assertExitCode(1);

    // What the case broke in the configuration is put right again: without
    // its keys the package reads from the release.
    $this->live();
    $this->site(['config/app.yaml' => "lang: en\ncontent:\n    pages: docs/pages\n    assets: docs/assets\n"]);
    app()->forgetInstance(Package::class);
    Nera::clearResolvedInstances();

    expect(($this->active)())->toBe($this->first)
        ->and(Nera::page('imprint')->html())->toContain('<h1>Imprint</h1>')
        ->and($this->disk->exists("nera/{$this->host->head}/manifest.json"))->toBeFalse()
        ->and($this->disk->exists("nera/{$this->host->head}/pages/imprint.md"))->toBeFalse();

    // A failure before the head of the branch is known names no commit.
    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->reason === $reason
        && $event->commit === ($named ? $this->host->head : null)
        && $event->activeCommit === $this->first
        && $event->message !== '');
    Event::assertDispatchedTimes(ContentUpdated::class, 1);
})->with([
    'the fetch breaks off in the middle' => [fn ($test) => $test->host->broken = [FakeHost::blob(large())], 'host'],
    'the host sends other bytes than the commit names' => [fn ($test) => $test->host->forged = [FakeHost::blob("# Changed\n") => '<script>'], 'host'],
    'the host cannot be reached' => [fn ($test) => Http::fake(['api.github.com/*' => Http::failedConnection()]), 'host', false],
    'a file is too large, as the listing says' => [fn ($test) => $test->host->sizes = ['docs/assets/big.png' => Sync::FILE_BYTES + 1], 'content'],
    'a file is too large, as it arrives' => [function ($test) {
        app()->bind(Sync::class, fn ($app) => new Sync($app, $app->make(Package::class), fileBytes: 100));
        $test->host->sizes = ['docs/assets/big.png' => 1];
    }, 'content'],
    'all of it is too large' => [fn ($test) => app()->bind(Sync::class, fn ($app) => new Sync($app, $app->make(Package::class), bytes: 150)), 'content'],
    'too many files' => [fn ($test) => app()->bind(Sync::class, fn ($app) => new Sync($app, $app->make(Package::class), files: 4)), 'content'],
    'the listing is cut off' => [fn ($test) => $test->host->truncated = true, 'content'],
    'the disk cannot be written' => [fn ($test) => file_put_contents($test->site().'/storage/disk/nera/'.$test->host->head, 'no folder'), 'storage'],
    'the token is refused' => [fn ($test) => config(['nera.token' => 'another-token']), 'unauthorized', false],
    'the repository is unknown' => [fn ($test) => config(['nera.repository' => 'acme/other']), 'not_found', false],
    'the branch is gone' => [fn ($test) => $test->host->head = null, 'not_found', false],
    'a key is missing' => [fn ($test) => config(['nera.token' => null]), 'configuration', false],
    'the host is no host' => [fn ($test) => config(['nera.host' => 'bitbucket']), 'configuration', false],
    'config/app.yaml is not valid' => [function ($test) {
        $test->site(['config/app.yaml' => "content:\n    pages: ../x\n"]);
        app()->forgetInstance(Package::class);
    }, 'configuration'],
]);

it('fails and reads from the release when config/nera.php names a disk that does not exist', function () {
    config(['nera.disk' => 'nowhere']);

    $this->artisan('nera:sync')->assertExitCode(1);

    expect(Nera::page('imprint')->html())->toBe("<h1>From the release</h1>\n");

    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->reason === 'storage' && $event->activeCommit === null);
});

it('reads from the release when there is no state at all', function () {
    expect(Nera::page('imprint')->html())->toBe("<h1>From the release</h1>\n");

    $this->host->broken = [FakeHost::blob($this->files['docs/pages/imprint.md'])];
    $this->artisan('nera:sync')->assertExitCode(1);

    expect(Nera::page('imprint')->html())->toBe("<h1>From the release</h1>\n")
        ->and($this->disk->allFiles('nera'))->toBe([]);

    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->commit === $this->first && $event->activeCommit === null);
});

it('reads from the release when a key of the live way is missing', function () {
    $this->artisan('nera:sync')->assertExitCode(0);
    config(['nera.token' => '']);

    expect(Nera::page('imprint')->html())->toBe("<h1>From the release</h1>\n");
});

it('knows no page of the release that the active state does not hold', function () {
    $this->site(['docs/pages/only-here.md' => "# Only in the release\n"]);
    $this->artisan('nera:sync')->assertExitCode(0);

    expect(Nera::has('only-here'))->toBeFalse()
        ->and(Nera::has('imprint'))->toBeTrue()
        ->and(Nera::has('imprint', 'fr'))->toBeFalse();
});

it('does nothing when the commit is already active', function () {
    $this->artisan('nera:sync')->assertExitCode(0);
    $requests = Http::recorded()->count();

    $this->artisan('nera:sync')->expectsOutputToContain('is live already')->assertExitCode(0);

    // The head of the branch is asked for, nothing else.
    expect(Http::recorded()->count())->toBe($requests + 1);
    Event::assertDispatchedTimes(ContentUpdated::class, 1);
});

it('fetches the head of the branch with nera:sync and exits with 0', function () {
    $head = $this->host->commit(['docs/pages/imprint.md' => "# Head\n"]);

    $this->artisan('nera:sync')->expectsOutputToContain("{$head} is live now")->assertExitCode(0);

    expect(($this->active)())->toBe($head);
});

it('fetches the commit --commit names', function () {
    $this->host->commit(['docs/pages/imprint.md' => "# Head\n"]);

    $this->artisan('nera:sync', ['--commit' => $this->first])->assertExitCode(0);

    expect(($this->active)())->toBe($this->first);
});

it('exits with 1 when nera:sync fails', function (string $commit) {
    $this->artisan('nera:sync', ['--commit' => $commit])->expectsOutputToContain('what was live stays live')->assertExitCode(1);

    expect($this->disk->allFiles('nera'))->toBe([]);
    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->reason === 'not_found');
})->with(['an unknown commit' => [str_repeat('ab', 20)], 'no commit' => ['../main'], 'a short hash' => ['abc1234']]);

it('exits with 0 and says so when the source is the release', function () {
    config(['nera.source' => 'release']);

    $this->artisan('nera:sync')->expectsOutputToContain('the pages come from the release')->assertExitCode(0);

    Http::assertNothingSent();
    Event::assertNotDispatched(ContentUpdated::class);
    Event::assertNotDispatched(ContentSyncFailed::class);
});

it('fetches nothing in a test of the app', function () {
    $this->app['env'] = 'testing';

    $this->artisan('nera:sync')->assertExitCode(0);

    Http::assertNothingSent();
    expect(Nera::page('imprint')->html())->toBe("<h1>From the release</h1>\n");
});

it('never stores a path that leaves its folder', function (string $folder, string $path) {
    $this->artisan('nera:sync')->assertExitCode(0);
    $this->host->commit(['docs/pages/imprint.md' => "# Changed\n"] + $this->files);
    $this->host->extra = [$folder => [$path]];

    $this->artisan('nera:sync')->assertExitCode(1);

    expect(($this->active)())->toBe($this->first)
        ->and(array_filter(Storage::disk('nera')->allFiles(), fn (string $file): bool => str_contains($file, 'evil')))->toBe([])
        ->and(glob($this->site().'/storage/*evil*'))->toBe([]);

    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->reason === 'content');
})->with([
    ['docs/pages', '../evil.md'],
    ['docs/pages', '../../../evil.md'],
    ['docs/pages', 'a/../../evil.md'],
    ['docs/pages', '/evil.md'],
    ['docs/assets', '../../evil.png'],
]);

it('serves assets of the active state under /nera-assets', function () {
    $this->site(['docs/assets/img/photo.png' => Bytes::PNG.'from the release', 'docs/assets/only-here.png' => Bytes::PNG]);

    // Without a state: the files of the release.
    $this->get('/nera-assets/img/photo.png')->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('/nera-assets/only-here.png')->assertOk();

    $this->artisan('nera:sync')->assertExitCode(0);

    $response = $this->get('/nera-assets/img/photo.png')->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->streamedContent())->toBe($this->files['docs/assets/img/photo.png']);

    $this->get('/nera-assets/terms.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('/nera-assets/only-here.png')->assertNotFound();
});

it('serves nothing but allowed file types below the asset folder', function (string $path) {
    $this->site(['docs/assets/logo.svg' => '<svg/>', 'docs/assets/.hidden.png' => Bytes::PNG, 'docs/assets/script.png' => '<?php', 'docs/assets/team.php.png' => Bytes::PNG, '.env' => 'SECRET']);
    $this->host->commit($this->files + ['docs/assets/logo.svg' => '<svg/>']);
    $this->disk->put('nera/secret.png', 'x');

    $this->get('/nera-assets/'.$path)->assertNotFound();

    $this->artisan('nera:sync')->assertExitCode(0);
    $this->disk->put("nera/{$this->host->head}/assets/logo.svg", '<svg/>');
    $this->disk->put("nera/{$this->host->head}/secret.png", 'x');

    $this->get('/nera-assets/'.$path)->assertNotFound();
})->with(['logo.svg', '.hidden.png', 'script.png', 'team.php.png', '../secret.png', '..%2Fsecret.png', '../pages/imprint.md', 'img/../../manifest.json', '../../../.env', 'img', '']);

it('runs the sync in the request of the webhook with the queue driver sync, and says so to nobody but the host', function () {
    $commit = $this->host->commit(['docs/pages/imprint.md' => "# Pushed\n"]);
    $body = json_encode(['ref' => 'refs/heads/content', 'after' => $commit, 'repository' => ['full_name' => 'acme/app'], 'commits' => []]);

    $this->call('POST', '/nera/webhook', server: $this->transformHeadersToServerVars([
        'X-GitHub-Event' => 'push',
        'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, 'hook-secret'),
    ]), content: $body)->assertStatus(202)->assertContent('');

    expect(($this->active)())->toBe($commit)
        ->and(Nera::page('imprint')->html())->toBe("<h1>Pushed</h1>\n");
});
