<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Tests\Support\Repository;

/*
 * php artisan nera:report: the message to Nera Pro. Reporting after a switch is open until session 8.
 */

const REPORT_URL = 'https://nera.test/content-reports/abc';

beforeEach(function () {
    $this->repository = new Repository($this->site());
    $this->commit = $this->repository->commit(['pages/imprint.md' => "# Imprint\n"]);

    config(['nera.report' => ['url' => REPORT_URL, 'secret' => 'the-secret']]);
    Http::preventStrayRequests();
});

it('posts the commit, the source and the branch as JSON to report.url', function () {
    Http::fake([REPORT_URL => Http::response(status: 204)]);

    $this->artisan('nera:report')->assertExitCode(0);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === REPORT_URL
        && $request->hasHeader('Content-Type', 'application/json')
        && $request->hasHeader('User-Agent', 'nera-laravel-content/'.Nera::version())
        && json_decode($request->body(), true) === [
            'commit' => $this->commit,
            'source' => 'release',
            'branch' => null,
            'content_tree' => $this->repository->git('rev-parse', 'HEAD:pages'),
            'package' => Nera::version(),
        ]);
});

it('signs timestamp and body with report.secret', function () {
    Http::fake([REPORT_URL => Http::response(status: 204)]);
    $this->travelTo('2026-12-28 12:00:00');

    expect(Artisan::call('nera:report'))->toBe(0)
        ->and(Artisan::output())->not->toContain('the-secret')->not->toContain('sha256');

    Http::assertSent(fn (Request $request): bool => $request->header('X-Nera-Timestamp') === [(string) now()->getTimestamp()]
        && $request->header('X-Nera-Signature') === ['sha256='.hash_hmac('sha256', now()->getTimestamp().'.'.$request->body(), 'the-secret')]);
});

it('reports the commit given as argument', function () {
    Http::fake([REPORT_URL => Http::response(status: 204)]);
    $this->repository->commit(['pages/imprint.md' => "# Changed\n"]);
    $sent = fn (): array => json_decode(Http::recorded()->last()[0]->body(), true);

    $this->artisan('nera:report', ['commit' => $this->commit])->assertExitCode(0);
    expect($sent()['commit'])->toBe($this->commit)
        ->and($sent()['content_tree'])->toBe($this->repository->git('rev-parse', $this->commit.':pages'));

    $this->artisan('nera:report', ['commit' => 'HEAD~1'])->assertExitCode(0);
    expect($sent()['commit'])->toBe($this->commit);

    // A deploy without Git names a commit nobody can look up here.
    $this->artisan('nera:report', ['commit' => str_repeat('AB', 20)])->assertExitCode(0);
    expect($sent()['commit'])->toBe(str_repeat('ab', 20))
        ->and($sent()['content_tree'])->toBeNull();
});

it('reports the head of the release when no commit is given', function () {
    Http::fake([REPORT_URL => Http::response(status: 204)]);
    $head = $this->repository->commit(['app/a.php' => 'x']);

    $this->artisan('nera:report')->assertExitCode(0);

    Http::assertSent(fn (Request $request): bool => $request['commit'] === $head);
});

it('exits with 0 and says so when report.url is not set', function (?string $url) {
    Http::fake();
    config(['nera.report.url' => $url]);

    $this->artisan('nera:report')->expectsOutputToContain('report.url is not set')->assertExitCode(0);

    Http::assertNothingSent();
})->with([null, '']);

it('exits with 1 and sends nothing when report.secret is not set', function () {
    Http::fake();
    config(['nera.report.secret' => null]);

    $this->artisan('nera:report')->expectsOutputToContain('report.secret is not set')->assertExitCode(1);

    Http::assertNothingSent();
});

it('exits with 1 when Nera Pro does not answer with a 2xx', function (int $status) {
    Http::fake([REPORT_URL => Http::response(status: $status, headers: ['Location' => 'https://nera.test/login'])]);

    $this->artisan('nera:report')->expectsOutputToContain("HTTP {$status}")->assertExitCode(1);

    Http::assertSentCount(1);
})->with([302, 401, 404, 422, 429, 500]);

it('exits with 1 when Nera Pro cannot be reached', function () {
    Http::fake([REPORT_URL => Http::failedConnection()]);

    $this->artisan('nera:report')->expectsOutputToContain('could not be reached')->assertExitCode(1);
});

it('exits with 1 when it knows no commit', function () {
    Http::fake();

    $this->artisan('nera:report', ['commit' => 'unknown'])->assertExitCode(1);

    // The live way has no active commit yet, and the release is not it.
    config(['nera.source' => 'branch']);
    $this->artisan('nera:report')->assertExitCode(1);

    config(['nera.source' => 'release']);
    $this->app->setBasePath(dirname($this->site()));
    $this->artisan('nera:report')->expectsOutputToContain('No commit is known')->assertExitCode(1);

    Http::assertNothingSent();
});

it('reports after every switch (source: branch)')->todo();
