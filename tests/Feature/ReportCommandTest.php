<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use NeraStatic\LaravelContent\Jobs\ReportCommit;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;
use NeraStatic\LaravelContent\Tests\Support\Repository;

/*
 * php artisan nera:report: the message to Nera Pro, from a deploy and after every switch of the live way.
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

    // The live way without a fetched state: the release is not what it would report.
    $this->live();
    $this->artisan('nera:report')->expectsOutputToContain('No commit is known')->assertExitCode(1);

    config(['nera.source' => 'release']);
    $this->app->setBasePath(dirname($this->site()));
    $this->artisan('nera:report')->expectsOutputToContain('No commit is known')->assertExitCode(1);

    Http::assertNothingSent();
});

describe('source: branch', function () {
    beforeEach(function () {
        $this->live();
        $this->host = new FakeHost;
        $this->fetched = $this->host->commit(['pages/imprint.md' => "# Imprint\n"]);
        $this->reports = fn (): array => Http::recorded(fn (Request $request): bool => $request->url() === REPORT_URL)
            ->map(fn (array $pair): array => json_decode($pair[0]->body(), true))->values()->all();
    });

    it('reports after every switch (source: branch)', function () {
        Http::fake([REPORT_URL => Http::response(status: 204)]);
        $this->travelTo('2026-12-28 12:00:00');

        $this->artisan('nera:sync')->assertExitCode(0);

        expect(($this->reports)())->toBe([[
            'commit' => $this->fetched,
            'source' => 'branch',
            'branch' => 'content',
            'content_tree' => null,
            'package' => Nera::version(),
        ]]);

        Http::assertSent(fn (Request $request): bool => $request->url() !== REPORT_URL
            || ($request->header('X-Nera-Timestamp') === [(string) now()->getTimestamp()]
                && $request->header('X-Nera-Signature') === ['sha256='.hash_hmac('sha256', now()->getTimestamp().'.'.$request->body(), 'the-secret')]
                // The token of the Git host goes to the Git host only.
                && ! $request->hasHeader('Authorization') && ! $request->hasHeader('PRIVATE-TOKEN')));

        // Nothing switched, nothing reported.
        $this->artisan('nera:sync')->assertExitCode(0);
        expect(($this->reports)())->toHaveCount(1);

        $second = $this->host->commit(['pages/imprint.md' => "# Changed\n"]);
        $this->artisan('nera:sync')->assertExitCode(0);

        expect(array_column(($this->reports)(), 'commit'))->toBe([$this->fetched, $second]);
    });

    it('reports nothing after a sync that failed', function () {
        Http::fake([REPORT_URL => Http::response(status: 204)]);
        $this->host->broken = [FakeHost::blob("# Imprint\n")];

        $this->artisan('nera:sync')->assertExitCode(1);

        expect(($this->reports)())->toBe([]);
    });

    it('switches even when Nera Pro does not take the report', function (Closure $answer) {
        Http::fake([REPORT_URL => $answer()]);

        $this->artisan('nera:sync')->assertExitCode(0);

        expect(json_decode(Storage::disk('nera')->get('nera/active.json'), true)['commit'])->toBe($this->fetched)
            ->and(($this->reports)())->toHaveCount(1);
    })->with(['an error' => [fn () => Http::response(status: 500)], 'no connection' => [fn () => Http::failedConnection()]]);

    it('tries a report three times on a queue', function () {
        expect((new ReportCommit($this->fetched))->tries)->toBe(3);

        Queue::fake();
        Http::fake([REPORT_URL => Http::response(status: 204)]);
        $this->artisan('nera:sync')->assertExitCode(0);

        Queue::assertPushed(fn (ReportCommit $job): bool => $job->commit === $this->fetched);
    });

    it('reports nothing after a switch without report.url', function () {
        config(['nera.report.url' => null]);
        Queue::fake();

        $this->artisan('nera:sync')->assertExitCode(0);

        Queue::assertNothingPushed();
    });

    it('reports the fetched commit with nera:report, not the one of the release', function () {
        Http::fake([REPORT_URL => Http::response(status: 204)]);
        $this->artisan('nera:sync')->assertExitCode(0);

        $this->artisan('nera:report')->assertExitCode(0);

        expect(($this->reports)())->toHaveCount(2)
            ->and(($this->reports)()[1])->toBe(['commit' => $this->fetched, 'source' => 'branch', 'branch' => 'content', 'content_tree' => null, 'package' => Nera::version()])
            ->and($this->fetched)->not->toBe($this->commit);
    });
});
