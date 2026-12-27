<?php

use Illuminate\Support\Facades\Artisan;
use NeraStatic\LaravelContent\Tests\Support\Repository;

/*
 * php artisan nera:guard. Rule 2 is open until session 8.
 */

beforeEach(function () {
    $this->repository = new Repository($this->site());
    $this->start = $this->repository->commit([
        'config/app.yaml' => "lang: en\ncontent:\n    pages: pages\n    assets: assets\n",
        'pages/imprint.md' => "# Imprint\n",
        'routes/web.php' => "<?php\n",
    ]);

    // Exit code and output of the command, from the start by default.
    $this->guard = fn (?string $from = null, string $to = 'HEAD'): array => [
        Artisan::call('nera:guard', ['from' => $from ?? $this->start, 'to' => $to]),
        Artisan::output(),
    ];
});

it('passes a Nera Pro commit that changes Markdown in the content folder', function () {
    $this->repository->commit(['pages/imprint.md' => "# Changed\n", 'pages/de/legal/übersicht neu.md' => "# New\n"], Repository::NERA_PRO);
    $this->repository->commit(['pages/imprint.md' => null], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(0)->and($output)->toContain('2 commits of Nera Pro checked');
});

it('passes a Nera Pro commit that adds an allowed file to the asset folder', function () {
    $this->repository->commit(['assets/img/photo.JPG' => 'x', 'assets/terms.pdf' => 'x'], Repository::NERA_PRO);

    expect(($this->guard)()[0])->toBe(0);
});

it('fails when a Nera Pro commit touches a file outside both folders', function (string $path) {
    $this->repository->commit([$path => 'x'], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)->and($output)->toContain($path);
})->with(['routes/web.php', 'pages.md', 'pages-old/a.md', 'app/pages/a.md', 'public/nera-assets/a.jpg', '.gitlab-ci.yml']);

it('fails when a Nera Pro commit removes a file outside both folders', function () {
    $this->repository->commit(['routes/web.php' => null], Repository::NERA_PRO);

    expect(($this->guard)()[0])->toBe(1);
});

it('fails when a Nera Pro commit touches config/app.yaml', function () {
    $this->repository->commit(['config/app.yaml' => "lang: de\n"], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)->and($output)->toContain('config/app.yaml');
});

it('fails when a Nera Pro commit adds a file that is not Markdown to the content folder', function (string $path) {
    $this->repository->commit([$path => 'x'], Repository::NERA_PRO);

    expect(($this->guard)()[0])->toBe(1);
})->with(['pages/a.php', 'pages/a.MD', 'pages/a.jpg', 'pages/.htaccess', 'pages/.hidden/a.md', 'pages/.md']);

it('fails when a Nera Pro commit adds a file type that is not allowed to the asset folder', function (string $path) {
    $this->repository->commit([$path => 'x'], Repository::NERA_PRO);

    expect(($this->guard)()[0])->toBe(1);
})->with(['assets/a.svg', 'assets/a.php', 'assets/a.jpg.php', 'assets/a.html', 'assets/a.md', 'assets/.htaccess', 'assets/jpg']);

it('fails when a Nera Pro commit adds a symbolic link', function (string $link) {
    @mkdir($this->site().'/assets');
    symlink('../.env', $this->site().'/'.$link);
    $this->repository->commit([], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)->and($output)->toContain($link);
})->with(['assets/photo.jpg', 'pages/env.md']);

it('fails when a Nera Pro commit renames a file out of the content folder', function () {
    mkdir($this->site().'/resources');
    $this->repository->git('mv', 'pages/imprint.md', 'resources/imprint.md');
    $this->repository->commit([], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)
        ->and($output)->toContain('resources/imprint.md')
        ->and($output)->not->toContain('pages/imprint.md');
});

it('fails when a Nera Pro commit renames a file into the content folder', function () {
    $this->repository->git('mv', 'routes/web.php', 'pages/web.md');
    $this->repository->commit([], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)->and($output)->toContain('routes/web.php');
});

it('knows a Nera Pro commit by the author or committer address in guard.authors', function (string $address) {
    config(['nera.guard.authors' => [$address]]);
    $this->repository->commit(['routes/web.php' => 'x'], author: 'nera@example.com');

    expect(($this->guard)()[0])->toBe(1);
})->with(['author' => 'nera@example.com', 'committer' => 'committer@example.com', 'upper case' => 'Nera@Example.com']);

it('knows a Nera Pro commit by the line in its message', function (string $message, int $exit) {
    $this->repository->commit(['routes/web.php' => 'x'], $message);

    expect(($this->guard)()[0])->toBe($exit);
})->with([
    'as Nera Pro writes it' => [Repository::NERA_PRO, 1],
    'with more below' => [Repository::NERA_PRO."\n\nCo-Authored-By: A <a@example.com>", 1],
    'only quoted in a sentence' => ['Look for "Edited in the Nera Pro editor." in a message', 0],
]);

it('passes any commit of somebody else', function () {
    config(['nera.guard.authors' => ['nera@example.com', '', null]]);
    $this->repository->commit(['routes/web.php' => 'x', 'assets/a.svg' => 'x', 'config/app.yaml' => "lang: de\n"]);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(0)->and($output)->toContain('0 commits of Nera Pro checked');
});

it('checks a Nera Pro commit below commits of somebody else and behind a merge', function () {
    $this->repository->git('checkout', '--quiet', '-b', 'content');
    $commit = $this->repository->commit(['routes/api.php' => 'x'], Repository::NERA_PRO);
    $this->repository->git('checkout', '--quiet', 'main');
    $this->repository->commit(['app/a.php' => 'x']);
    $this->repository->git('merge', '--quiet', '--no-ff', '--message=Merge', 'content');
    $this->repository->commit(['routes/api.php' => null]);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)->and($output)->toContain(substr($commit, 0, 10).'  routes/api.php');
});

it('reads the folders from config/app.yaml as it was before the commit', function () {
    $this->repository->commit(['config/app.yaml' => "content:\n    pages: routes\n", 'routes/a.md' => 'x'], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)->and($output)->toContain('config/app.yaml')->and($output)->toContain('routes/a.md');

    // From here on, after somebody else has moved the folder, it counts.
    $moved = $this->repository->commit(['config/app.yaml' => "content:\n    pages: docs\n"]);
    $this->repository->commit(['docs/a.md' => 'x'], Repository::NERA_PRO);
    expect(($this->guard)($moved)[0])->toBe(0);

    $this->repository->commit(['pages/imprint.md' => 'x'], Repository::NERA_PRO);
    expect(($this->guard)($moved)[0])->toBe(1);
});

it('takes the default folders when there was no config/app.yaml', function () {
    $from = $this->repository->commit(['config/app.yaml' => null]);
    $this->repository->commit(['pages/a.md' => 'x', 'assets/a.png' => 'x'], Repository::NERA_PRO);

    expect(($this->guard)($from)[0])->toBe(0);
});

it('names every commit and path it refuses and exits with 1', function () {
    $first = $this->repository->commit(['routes/web.php' => 'x', 'app/a.php' => 'x', 'pages/a.md' => 'x'], Repository::NERA_PRO);
    $second = $this->repository->commit(["evil\e[2K<info>.php" => 'x'], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)
        ->and($output)->toContain('rule 1  '.substr($first, 0, 10).'  app/a.php')
        ->and($output)->toContain('rule 1  '.substr($first, 0, 10).'  routes/web.php')
        ->and($output)->toContain('rule 1  '.substr($second, 0, 10).'  evil\033[2K<info>.php')
        ->and($output)->not->toContain('pages/a.md');
});

it('exits with 2 when a revision is unknown or there is no repository', function () {
    expect(($this->guard)('unknown')[0])->toBe(2)
        ->and(($this->guard)(str_repeat('0', 40))[0])->toBe(2)
        ->and(($this->guard)(null, 'unknown')[0])->toBe(2)
        ->and(($this->guard)('--all')[0])->toBe(2);

    // An app in a subfolder of a repository: its paths would not match.
    $this->app->setBasePath($this->site().'/routes');
    expect(($this->guard)()[0])->toBe(2);

    $this->app->setBasePath(dirname($this->site()));
    expect(($this->guard)()[0])->toBe(2);
});

it('exits with 2 when config/app.yaml was not valid before the commit', function () {
    $from = $this->repository->commit(['config/app.yaml' => "content:\n    pages: ../x\n"]);
    $this->repository->commit(['pages/a.md' => 'x'], Repository::NERA_PRO);

    expect(($this->guard)($from)[0])->toBe(2);
});

it('exits with 2 when the history is cut off inside the range', function () {
    $this->repository->commit(['routes/web.php' => 'x'], Repository::NERA_PRO);
    $this->repository->commit(['pages/a.md' => 'x'], Repository::NERA_PRO);

    $clone = $this->site().'/clone';
    $this->repository->git('clone', '--quiet', '--depth=1', 'file://'.$this->site(), $clone);
    (new Repository($clone))->git('fetch', '--quiet', '--depth=1', 'origin', $this->start);
    $this->app->setBasePath($clone);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(2)->and($output)->toContain('--unshallow');
});

it('exits with 2 with source: branch, as long as rule 2 is missing', function () {
    config(['nera.source' => 'branch']);

    expect(($this->guard)()[0])->toBe(2);
});

it('fails on main when a changed content file differs from the content branch (source: branch)')->todo();
it('passes on main when every changed content file equals the content branch (source: branch)')->todo();
it('exits with 2 when the content branch is not known locally (source: branch)')->todo();
