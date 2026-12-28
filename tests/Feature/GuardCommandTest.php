<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use NeraStatic\LaravelContent\Tests\Support\Bytes;
use NeraStatic\LaravelContent\Tests\Support\Repository;

/*
 * php artisan nera:guard.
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
    $this->repository->commit(['assets/img/photo.JPG' => Bytes::JPEG, 'assets/terms.pdf' => Bytes::PDF, 'assets/img/Screenshot 2026-12-28 at 10.30.15.png' => Bytes::PNG], Repository::NERA_PRO);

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

it('refuses a Nera Pro commit with an asset that is not what its name says', function (string $path, string $content) {
    $commit = $this->repository->commit(['pages/imprint.md' => "# Fine\n", $path => $content], Repository::NERA_PRO);

    [$exit, $output] = ($this->guard)();

    expect($exit)->toBe(1)->and($output)->toContain('rule 1  '.substr($commit, 0, 10).'  '.$path)
        ->and(substr_count($output, 'rule 1'))->toBe(1);
})->with([
    'PHP named as a JPEG' => ['assets/img/photo.jpg', '<?php echo 1;'],
    'HTML named as a PNG' => ['assets/page.png', '<!doctype html><script></script>'],
    'an SVG named as a GIF' => ['assets/logo.gif', '<svg xmlns="http://www.w3.org/2000/svg"/>'],
    'a PNG named as a PDF' => ['assets/terms.pdf', Bytes::PNG],
    'an MP4 named as an AVIF' => ['assets/a.avif', "\x00\x00\x00\x18ftypisom\x00\x00\x00\x00mp41"],
    'an empty file' => ['assets/a.webp', ''],
    'a real JPEG whose name carries .php' => ['assets/img/team.php.jpg', Bytes::JPEG],
    'a real PNG whose name carries .PHP8' => ['assets/img/team.PHP8.2026.png', Bytes::PNG],
    'a real PDF whose name carries .sh' => ['assets/run.sh.pdf', Bytes::PDF],
]);

it('passes a Nera Pro commit with every allowed type, and one that removes a file that is none', function () {
    $this->repository->commit(['assets/old.jpg' => '<?php // put there by a developer']);
    $from = $this->repository->git('rev-parse', 'HEAD');
    $this->repository->commit([
        'assets/a.jpg' => Bytes::JPEG, 'assets/a.jpeg' => Bytes::JPEG, 'assets/a.png' => Bytes::PNG, 'assets/a.gif' => Bytes::GIF,
        'assets/a.webp' => Bytes::WEBP, 'assets/a.avif' => Bytes::AVIF, 'assets/a.pdf' => Bytes::PDF, 'assets/php.jpg' => Bytes::JPEG,
        'assets/b.avif' => "\x00\x00\x00\x1Cftypmif1\x00\x00\x00\x00mif1avifmiaf",
        'assets/old.jpg' => null,
    ], Repository::NERA_PRO);

    expect(($this->guard)($from)[0])->toBe(0);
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
    'only quoted in a sentence' => ['Look for "Nera-Pro: content" in a message', 0],
    'the line that says what happened, alone' => ["Update a page\n\nEdited in the Nera Pro editor.", 0],
    'with space around it' => ["Create a page\n\nCreated in the Nera Pro editor.\n\n  Nera-Pro: content \r\n", 1],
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
    $this->repository->commit(['pages/a.md' => 'x', 'assets/a.png' => Bytes::PNG], Repository::NERA_PRO);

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

describe('rule 2 (source: branch)', function () {
    beforeEach(function () {
        config(['nera.source' => 'branch']);

        // The remote: its content branch starts where main stands.
        $this->origin = $this->site().'-origin';
        $this->repository->git('clone', '--quiet', '--bare', $this->site(), $this->origin);
        $this->repository->git('remote', 'add', 'origin', $this->origin);

        // A commit on the content branch of the remote, as Nera Pro makes it,
        // known here after a fetch. The work stays on main.
        $this->content = function (array $files): string {
            $this->repository->git('checkout', '--quiet', '-B', 'content', $this->pushed ? 'origin/content' : 'main');
            $this->pushed = true;
            $commit = $this->repository->commit($files, Repository::NERA_PRO);
            $this->repository->git('push', '--quiet', 'origin', 'content');
            $this->repository->git('checkout', '--quiet', 'main');
            $this->repository->git('fetch', '--quiet', 'origin');

            return $commit;
        };
        $this->pushed = false;
        $this->merge = fn () => $this->repository->git('merge', '--quiet', '--no-ff', '--message=Merge the content', 'origin/content');
        ($this->content)(['pages/terms.md' => "# Terms\n"]);
    });

    afterEach(function () {
        (new Filesystem)->deleteDirectory($this->origin);
    });

    it('passes on main when every changed content file equals the content branch (source: branch)', function () {
        ($this->merge)();
        $from = $this->repository->git('rev-parse', 'HEAD');
        ($this->content)(['pages/imprint.md' => "# Changed\n", 'assets/a.png' => Bytes::PNG, 'pages/terms.md' => null]);
        ($this->merge)();
        $this->repository->commit(['routes/web.php' => 'code may change on main']);

        [$exit, $output] = ($this->guard)($from);

        expect($exit)->toBe(0)->and($output)->toContain('3 changed content files checked');
    });

    it('passes when the content was merged without its history', function () {
        ($this->content)(['pages/imprint.md' => "# Changed\n"]);
        $this->repository->git('merge', '--quiet', '--squash', 'origin/content');
        $this->repository->commit([], 'Content of this week');

        expect(($this->guard)()[0])->toBe(0);
    });

    it('passes when the content branch moved on after it was merged', function () {
        ($this->content)(['pages/imprint.md' => "# Merged\n", 'pages/new.md' => "# New\n"]);
        ($this->merge)();
        ($this->content)(['pages/imprint.md' => "# Published a minute later\n", 'pages/new.md' => null]);

        [$exit, $output] = ($this->guard)();

        expect($exit)->toBe(0)->and($output)->toContain('3 changed content files checked');
    });

    it('fails on main when a changed content file differs from the content branch (source: branch)', function (array $files) {
        ($this->content)(['pages/imprint.md' => "# Changed\n", 'assets/a.png' => Bytes::PNG]);
        ($this->merge)();
        $from = $this->repository->git('rev-parse', 'HEAD');
        $commit = $this->repository->commit($files, 'A quick fix on main');

        [$exit, $output] = ($this->guard)($from);

        expect($exit)->toBe(1);

        foreach (array_keys($files) as $path) {
            expect($output)->toContain('rule 2  '.substr($commit, 0, 10).'  '.$path);
        }
    })->with([
        'a page changed' => [['pages/imprint.md' => "# Changed on main\n"]],
        'a page added' => [['pages/de/only-on-main.md' => "# New\n"]],
        'a page removed' => [['pages/terms.md' => null]],
        'an asset replaced' => [['assets/a.png' => 'y']],
        'two at once' => [['pages/imprint.md' => "# Changed on main\n", 'assets/b.png' => 'x']],
    ]);

    it('fails for a content file that was changed on main and never merged', function () {
        $commit = $this->repository->commit(['pages/imprint.md' => "# Changed on main\n"]);

        [$exit, $output] = ($this->guard)();

        expect($exit)->toBe(1)->and($output)->toContain('rule 2  '.substr($commit, 0, 10).'  pages/imprint.md')->not->toContain('pages/terms.md');
    });

    it('looks only at the two folders', function () {
        $this->repository->commit(['routes/web.php' => 'x', 'pages.md' => 'x', 'config/app.yaml' => "lang: en\ncontent:\n    pages: pages\n    assets: assets\n# a note\n"]);

        [$exit, $output] = ($this->guard)();

        expect($exit)->toBe(0)->and($output)->toContain('0 changed content files checked');
    });

    it('takes a path with the signs of a pattern literally', function () {
        ($this->content)(['pages/a[1]*.md' => "# One\n", 'pages/a1.md' => "# Other\n"]);
        ($this->merge)();
        ($this->content)(['pages/a[1]*.md' => "# Moved on\n", 'pages/a1.md' => "# On main only\n"]);
        $commit = $this->repository->commit(['pages/a[1]*.md' => "# On main only\n"]);

        [$exit, $output] = ($this->guard)();

        expect($exit)->toBe(1)->and($output)->toContain('rule 2  '.substr($commit, 0, 10).'  pages/a[1]*.md');
    });

    it('checks rule 1 as well', function () {
        $commit = $this->repository->commit(['routes/web.php' => 'x'], Repository::NERA_PRO);

        [$exit, $output] = ($this->guard)();

        expect($exit)->toBe(1)->and($output)->toContain('rule 1  '.substr($commit, 0, 10).'  routes/web.php');
    });

    it('compares with the remote --remote names', function () {
        $this->repository->git('remote', 'rename', 'origin', 'upstream');
        $this->repository->commit(['pages/imprint.md' => "# Changed on main\n"]);

        expect(Artisan::call('nera:guard', ['from' => $this->start, '--remote' => 'upstream']))->toBe(1)
            ->and(Artisan::call('nera:guard', ['from' => $this->start]))->toBe(2);
    });

    it('exits with 2 when the content branch is not known locally (source: branch)', function () {
        $this->repository->git('update-ref', '-d', 'refs/remotes/origin/content');
        $this->repository->commit(['pages/imprint.md' => "# Changed\n"]);

        [$exit, $output] = ($this->guard)();

        expect($exit)->toBe(2)->and($output)->toContain('git fetch origin content:refs/remotes/origin/content');
    });

    it('exits with 2 for a remote or a branch Git cannot be asked for', function (string $remote, string $branch) {
        config(['nera.branch' => $branch]);

        expect(Artisan::call('nera:guard', ['from' => $this->start, '--remote' => $remote]))->toBe(2);
    })->with([['--upload-pack=x', 'content'], ['origin', '-x'], ['origin', 'a b'], ['origin', '']]);

    it('does not apply when the source is the release', function () {
        config(['nera.source' => 'release']);
        $this->repository->git('update-ref', '-d', 'refs/remotes/origin/content');
        $this->repository->commit(['pages/imprint.md' => "# Changed on main\n"]);

        expect(($this->guard)()[0])->toBe(0);
    });
});
