<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Events\ContentUpdated;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Jobs\SyncContent;
use NeraStatic\LaravelContent\NeraContentServiceProvider;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;

/*
 * POST /nera/webhook.
 */

beforeEach(function () {
    $this->site([
        'config/app.yaml' => "lang: en\ncontent:\n    pages: docs/pages\n    assets: docs/assets\n",
        'docs/pages/imprint.md' => "# From the release\n",
    ]);
    $this->live();
    Queue::fake();
    Event::fake([ContentUpdated::class, ContentSyncFailed::class]);
    Http::preventStrayRequests();

    $this->commit = str_repeat('1a', 20);

    // A push as GitHub delivers it, signed with the secret unless another one is given.
    $this->github = function (array $push = [], array $headers = [], ?string $secret = 'hook-secret', ?string $body = null): TestResponse {
        $body ??= json_encode(array_replace_recursive([
            'ref' => 'refs/heads/content',
            'after' => $this->commit,
            'deleted' => false,
            'forced' => false,
            'repository' => ['full_name' => 'acme/app'],
            'commits' => [['added' => [], 'modified' => ['docs/pages/imprint.md'], 'removed' => []]],
        ], $push));

        return $this->call('POST', '/nera/webhook', server: $this->transformHeadersToServerVars($headers + array_filter([
            'Content-Type' => 'application/json',
            'X-GitHub-Event' => 'push',
            'X-Hub-Signature-256' => $secret === null ? null : 'sha256='.hash_hmac('sha256', $body, $secret),
        ])), content: $body);
    };

    // The same from GitLab.
    $this->gitlab = function (array $push = [], array $headers = [], ?string $body = null): TestResponse {
        config(['nera.host' => 'gitlab']);

        return $this->call('POST', '/nera/webhook', server: $this->transformHeadersToServerVars(array_filter($headers + [
            'Content-Type' => 'application/json',
            'X-Gitlab-Event' => 'Push Hook',
            'X-Gitlab-Token' => 'hook-secret',
        ])), content: $body ?? json_encode(array_replace_recursive([
            'ref' => 'refs/heads/content',
            'after' => $this->commit,
            'project' => ['path_with_namespace' => 'acme/app'],
            'commits' => [['added' => [], 'modified' => ['routes/web.php'], 'removed' => []]],
        ], $push)));
    };
});

it('is not registered when the source is the release', function () {
    $routes = fn (): array => array_map(fn ($route) => $route->uri(), Route::getRoutes()->getRoutes());

    expect($routes())->toContain('nera/webhook')->toContain('nera-assets/{path}');

    // An app of its own, set up without the live way.
    config(['nera.source' => 'release']);
    $this->refreshApplication();

    expect($routes())->not->toContain('nera/webhook')->not->toContain('nera-assets/{path}');
});

it('is registered by the service provider when the source is the branch', function () {
    config(['nera.source' => 'branch']);
    Route::setRoutes(new RouteCollection);

    app()->getProvider(NeraContentServiceProvider::class)->boot();

    $route = Route::getRoutes()->getByName('nera.webhook');

    expect($route->uri())->toBe('nera/webhook')
        ->and($route->methods())->toBe(['POST'])
        // No session, no CSRF token, and a limit.
        ->and($route->gatherMiddleware())->toBe(['throttle:60,1'])
        ->and(Route::getRoutes()->getByName('nera.assets')->gatherMiddleware())->toBe([]);
});

it('refuses a GitHub delivery with a wrong or missing signature with 403', function (?string $secret, array $headers) {
    ($this->github)([], $headers, $secret)->assertForbidden();

    Queue::assertNothingPushed();
    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->reason === 'unauthorized_delivery' && $event->commit === null && $event->activeCommit === null);
})->with([
    'another secret' => ['another-secret', []],
    'no signature' => [null, []],
    'the secret itself as the signature' => [null, ['X-Hub-Signature-256' => 'hook-secret']],
    'a signature without its prefix' => [null, ['X-Hub-Signature-256' => hash_hmac('sha256', '', 'hook-secret')]],
    'the token of GitLab' => [null, ['X-Gitlab-Token' => 'hook-secret']],
]);

it('refuses a GitHub delivery whose body was changed after it was signed', function () {
    $body = json_encode(['ref' => 'refs/heads/content', 'after' => $this->commit, 'repository' => ['full_name' => 'acme/app']]);

    ($this->github)([], ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, 'hook-secret')], null, $body.' ')->assertForbidden();

    Queue::assertNothingPushed();
});

it('refuses a GitLab delivery with a wrong or missing token with 403', function (array $headers) {
    ($this->gitlab)([], $headers)->assertForbidden();

    Queue::assertNothingPushed();
    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->reason === 'unauthorized_delivery');
})->with([
    'another token' => [['X-Gitlab-Token' => 'another-secret']],
    'no token' => [['X-Gitlab-Token' => null]],
    'a longer token' => [['X-Gitlab-Token' => 'hook-secret ']],
    'the signature of GitHub' => [['X-Gitlab-Token' => null, 'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', '', 'hook-secret')]],
]);

it('refuses every delivery with 403 when no secret is configured', function (mixed $secret) {
    config(['nera.webhook_secret' => $secret]);

    ($this->github)([], [], is_string($secret) ? $secret : '')->assertForbidden();
    ($this->gitlab)([], ['X-Gitlab-Token' => is_string($secret) ? $secret : ''])->assertForbidden();
    ($this->gitlab)([], ['X-Gitlab-Token' => null])->assertForbidden();

    Queue::assertNothingPushed();
})->with(['nothing' => [null], 'an empty secret' => [''], 'no text' => [false]]);

it('names the active commit when it refuses a delivery', function () {
    Storage::disk('nera')->put('nera/active.json', json_encode(['commit' => str_repeat('2b', 20)]));

    ($this->github)([], [], 'another-secret')->assertForbidden();

    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->activeCommit === str_repeat('2b', 20));
    expect(json_decode(Storage::disk('nera')->get('nera/active.json'), true)['commit'])->toBe(str_repeat('2b', 20));
});

it('answers a push to the content branch that touches the content folder with 202 and queues the sync', function () {
    ($this->github)()->assertStatus(202);

    Queue::assertPushed(SyncContent::class, 1);
    Queue::assertPushed(fn (SyncContent $job): bool => $job->queue === null && $job->connection === null);
    Event::assertNotDispatched(ContentSyncFailed::class);
});

it('takes the repository in any case of its letters', function () {
    ($this->github)(['repository' => ['full_name' => 'ACME/App']])->assertStatus(202);
    ($this->gitlab)(['project' => ['path_with_namespace' => 'Acme/APP']])->assertStatus(202);
});

it('takes a push that touches only the asset folder', function (string $change) {
    ($this->github)(['commits' => [['modified' => [], $change => ['docs/assets/img/photo.png']]]])->assertStatus(202);

    Queue::assertPushed(SyncContent::class, 1);
})->with(['added', 'modified', 'removed']);

it('answers a push to another branch with 204 and does nothing', function (string $ref) {
    ($this->github)(['ref' => $ref])->assertNoContent();
    ($this->gitlab)(['ref' => $ref])->assertNoContent();

    Queue::assertNothingPushed();
    Event::assertNotDispatched(ContentSyncFailed::class);
})->with(['refs/heads/main', 'refs/heads/content-2', 'refs/heads/feature/content', 'refs/tags/content', 'content']);

it('answers a push of another repository with 204 and does nothing', function () {
    ($this->github)(['repository' => ['full_name' => 'acme/other']])->assertNoContent();
    ($this->github)(['repository' => ['full_name' => null]])->assertNoContent();
    ($this->gitlab)(['project' => ['path_with_namespace' => 'acme/app/sub']])->assertNoContent();

    Queue::assertNothingPushed();
});

it('answers a push that touches neither folder with 204 and does nothing', function (array $paths) {
    ($this->github)(['commits' => [['modified' => $paths], ['added' => ['README.md'], 'modified' => [], 'removed' => ['app/Old.php']]]])->assertNoContent();

    Queue::assertNothingPushed();
})->with([
    'code' => [['routes/web.php', 'config/app.yaml']],
    'folders that only begin alike' => [['docs/pages-old/a.md', 'docs/assets.txt', 'docs/pages']],
    'the default folders, which this app does not use' => [['pages/imprint.md', 'assets/a.png']],
]);

it('takes a push whose files it cannot know (forced, no commits, GitLab) as touching', function () {
    $code = [['added' => [], 'modified' => ['routes/web.php'], 'removed' => []]];

    ($this->github)(['forced' => true, 'commits' => $code])->assertStatus(202);
    ($this->github)(['commits' => null])->assertStatus(202);
    ($this->github)([], [], 'hook-secret', json_encode(['ref' => 'refs/heads/content', 'after' => $this->commit, 'repository' => ['full_name' => 'acme/app'], 'commits' => []]))->assertStatus(202);
    ($this->github)(['commits' => [['added' => 'no list']]])->assertStatus(202);
    ($this->github)(['commits' => array_fill(0, 2048, $code[0])])->assertStatus(202);
    ($this->gitlab)(['commits' => $code])->assertStatus(202);

    Queue::assertPushed(SyncContent::class, 6);
});

it('answers a deleted branch with 204 and keeps the active state', function () {
    Storage::disk('nera')->put('nera/active.json', json_encode(['commit' => str_repeat('2b', 20)]));

    ($this->github)(['deleted' => true])->assertNoContent();
    ($this->github)(['after' => str_repeat('0', 40)])->assertNoContent();
    ($this->gitlab)(['after' => str_repeat('0', 40)])->assertNoContent();

    Queue::assertNothingPushed();
    expect(json_decode(Storage::disk('nera')->get('nera/active.json'), true)['commit'])->toBe(str_repeat('2b', 20));
});

it('answers another event, a ping and an unreadable body with 204', function () {
    ($this->github)([], ['X-GitHub-Event' => 'ping'])->assertNoContent();
    ($this->github)([], ['X-GitHub-Event' => 'pull_request'])->assertNoContent();
    ($this->github)([], ['X-GitHub-Event' => null])->assertNoContent();
    ($this->github)([], [], 'hook-secret', 'payload=%7B%7D')->assertNoContent();
    ($this->github)([], [], 'hook-secret', '"text"')->assertNoContent();
    ($this->github)([], [], 'hook-secret', '')->assertNoContent();
    ($this->github)(['after' => 'main'])->assertNoContent();
    ($this->github)(['after' => null])->assertNoContent();
    ($this->gitlab)([], ['X-Gitlab-Event' => 'Tag Push Hook'])->assertNoContent();
    ($this->gitlab)([], ['X-Gitlab-Event' => 'Merge Request Hook'])->assertNoContent();
    ($this->gitlab)([], [], '{')->assertNoContent();

    Queue::assertNothingPushed();
    Event::assertNotDispatched(ContentSyncFailed::class);
});

it('answers only to POST', function () {
    $this->get('/nera/webhook')->assertStatus(405);
});

it('syncs the head of the branch, whatever commit the push names', function () {
    $host = new FakeHost;
    $older = $host->commit(['docs/pages/imprint.md' => "# Older\n"]);
    $host->commit(['docs/pages/imprint.md' => "# Head\n"]);

    // What a queue worker does with each job, the last one first.
    $work = fn () => app()->call([Queue::pushed(SyncContent::class)->last(), 'handle']);

    ($this->github)()->assertStatus(202);
    $work();

    expect(Nera::page('imprint')->html())->toBe("<h1>Head</h1>\n");

    // A delivery that arrives late, or again, names an older commit: the head stays live.
    $this->commit = $older;
    ($this->github)()->assertStatus(202);
    $work();

    expect(Nera::page('imprint')->html())->toBe("<h1>Head</h1>\n");
    Event::assertDispatchedTimes(ContentUpdated::class, 1);
    Event::assertNotDispatched(ContentSyncFailed::class);
});

/*
 * The signing token of GitLab (Standard Webhooks).
 */

/** The headers GitLab sends with a signing token: id, time stamp and signature. */
function signedByGitLab(string $body, string $key = 'the key of the hook', ?int $time = null, string $id = 'msg_1'): array
{
    $time ??= now()->getTimestamp();

    return [
        'X-Gitlab-Token' => null,
        'webhook-id' => $id,
        'webhook-timestamp' => (string) $time,
        'webhook-signature' => 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$time}.{$body}", $key, true)),
    ];
}

/** A push as GitLab delivers it. */
function gitLabPush(string $commit): string
{
    return json_encode(['ref' => 'refs/heads/content', 'after' => $commit, 'project' => ['path_with_namespace' => 'acme/app']]);
}

it('takes a GitLab delivery signed with the signing token', function () {
    config(['nera.webhook_secret' => 'whsec_'.base64_encode('the key of the hook')]);
    $body = gitLabPush($this->commit);

    ($this->gitlab)([], signedByGitLab($body), $body)->assertStatus(202);

    // GitLab may send several signatures; one of them has to fit.
    $headers = signedByGitLab($body);
    $headers['webhook-signature'] = 'v1,'.base64_encode('another').' '.$headers['webhook-signature'];
    ($this->gitlab)([], $headers, $body)->assertStatus(202);

    Queue::assertPushed(SyncContent::class, 2);
    Event::assertNotDispatched(ContentSyncFailed::class);
});

it('refuses a GitLab delivery that the signing token did not sign with 403', function (Closure $headers, ?string $sent = null) {
    $token = 'whsec_'.base64_encode('the key of the hook');
    config(['nera.webhook_secret' => $token]);
    $body = gitLabPush($this->commit);

    ($this->gitlab)([], $headers($body, $token), $sent ?? $body)->assertForbidden();

    Queue::assertNothingPushed();
    Event::assertDispatched(fn (ContentSyncFailed $event): bool => $event->reason === 'unauthorized_delivery');
})->with([
    'another key' => [fn (string $body) => signedByGitLab($body, 'another key')],
    'no signature' => [fn (string $body) => ['webhook-signature' => null] + signedByGitLab($body)],
    'no id' => [fn (string $body) => ['webhook-id' => null] + signedByGitLab($body)],
    'no time stamp' => [fn (string $body) => ['webhook-timestamp' => null] + signedByGitLab($body)],
    'a time stamp that is no number' => [fn (string $body) => ['webhook-timestamp' => 'now'] + signedByGitLab($body)],
    'another id than the signed one' => [fn (string $body) => ['webhook-id' => 'msg_2'] + signedByGitLab($body)],
    'another time stamp than the signed one' => [fn (string $body) => ['webhook-timestamp' => (string) (now()->getTimestamp() + 1)] + signedByGitLab($body)],
    'a body changed after it was signed' => [fn (string $body) => signedByGitLab($body), gitLabPush(str_repeat('2b', 20))],
    'a signature without its version' => [fn (string $body) => ['webhook-signature' => substr(signedByGitLab($body)['webhook-signature'], 3)] + signedByGitLab($body)],
    'a delivery recorded ten minutes ago' => [fn (string $body) => signedByGitLab($body, time: now()->getTimestamp() - 600)],
    'a delivery from ten minutes ahead' => [fn (string $body) => signedByGitLab($body, time: now()->getTimestamp() + 600)],
    'the signing token as a plain token' => [fn (string $body, string $token) => ['X-Gitlab-Token' => $token]],
    'the key as a plain token' => [fn () => ['X-Gitlab-Token' => 'the key of the hook']],
]);

it('refuses every delivery when the signing token holds no key', function (string $token) {
    config(['nera.webhook_secret' => $token]);
    $body = gitLabPush($this->commit);

    ($this->gitlab)([], signedByGitLab($body, ''), $body)->assertForbidden();
    ($this->gitlab)([], ['X-Gitlab-Token' => $token], $body)->assertForbidden();

    Queue::assertNothingPushed();
})->with(['nothing after the prefix' => ['whsec_'], 'no base64' => ['whsec_not base64!']]);

it('takes a signed delivery a few minutes old, and reads a plain secret as before', function () {
    config(['nera.webhook_secret' => 'whsec_'.base64_encode('the key of the hook')]);
    $body = gitLabPush($this->commit);

    ($this->gitlab)([], signedByGitLab($body, time: now()->getTimestamp() - 240), $body)->assertStatus(202);

    // GitHub signs with the secret as it is, whatever it begins with.
    config(['nera.host' => 'github']);
    ($this->github)([], [], 'whsec_'.base64_encode('the key of the hook'))->assertStatus(202);
});
