<?php

use Illuminate\Support\Facades\Artisan;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Tests\Support\FakeHost;
use NeraStatic\LaravelContent\Tests\Support\Repository;

/*
 * php artisan nera:status.
 */

beforeEach(function () {
    $this->site([
        'config/app.yaml' => "lang: en\ncontent:\n    pages: docs/pages\n    assets: docs/assets\n",
        'docs/pages/imprint.md' => "# Imprint\n",
        'docs/pages/legal/terms.md' => "# Terms\n",
        'docs/pages/notes.txt' => 'no page',
        'docs/pages/.draft.md' => 'no page',
        'docs/pages/de/imprint.md' => "---\nlang: de\n---\n# Impressum\n",
        'docs/assets/a.png' => 'x',
        'public/index.php' => '',
    ]);
    symlink('../docs/assets', $this->site().'/public/nera-assets');
    config(['nera.guard.authors' => ['nera@example.com']]);

    $this->status = function (): array {
        $exit = Artisan::call('nera:status', ['--json' => true]);

        return ['exit' => $exit] + json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    };
});

it('shows the source, the folders, the default language and the pages per language', function () {
    expect(Artisan::call('nera:status'))->toBe(0);

    $output = Artisan::output();

    foreach (['release', 'docs/pages', 'docs/assets', 'Default language', 'de: 1, en: 2'] as $text) {
        expect($output)->toContain($text);
    }

    expect($output)->not->toContain('WARN')->not->toContain('ERROR');
});

it('shows the html list and the names in it that are ignored', function () {
    config(['nera.html' => ['span', 'script', 'br', '<b>', 7]]);

    expect(($this->status)()['html'])->toBe(['allowed' => ['br', 'span'], 'ignored' => ['script', '<b>', 'int']]);

    Artisan::call('nera:status');

    expect(Artisan::output())->toContain('br, span')->toContain('script, <b>, int');
});

it('shows the active commit', function () {
    expect(($this->status)()['commit'])->toBeNull();

    $commit = (new Repository($this->site()))->commit([]);

    expect(($this->status)()['commit'])->toBe($commit);
});

it('warns about a file in a language folder without its lang', function (array $files, string $warning) {
    $this->site($files);

    $status = ($this->status)();

    expect($status['exit'])->toBe(0)
        ->and($status['warnings'])->toHaveCount(1)
        ->and($status['warnings'][0])->toContain($warning);
})->with([
    'next to a page that names it' => [['docs/pages/de/terms.md' => "# AGB\n"], 'docs/pages/de/terms.md: lies in the folder of a language but does not say `lang: de`'],
    'the only file of the folder' => [['docs/pages/pt_BR/a.md' => "# A\n"], 'docs/pages/pt_BR/a.md: lies in the folder'],
    'a lang elsewhere' => [['docs/pages/legal/agb.md' => "---\nlang: de\n---\n"], 'docs/pages/legal/agb.md: its `lang` is `de`'],
    'a lang that is no text' => [['docs/pages/a.md' => "---\nlang: [de]\n---\n"], 'something that is no text'],
    'frontmatter that does not parse' => [['docs/pages/a.md' => "---\ntitle: a: b\n---\n"], 'docs/pages/a.md: the frontmatter could not be read'],
]);

it('counts a page exactly when Nera::has() knows it', function () {
    $this->site(['docs/pages/de/terms.md' => "# AGB\n", 'docs/pages/fr/a.md' => "---\nlang: de\n---\n"]);

    expect(($this->status)()['pages'])->toBe(['de' => 1, 'en' => 3])
        ->and(Nera::has('de/terms', 'en'))->toBeTrue()
        ->and(Nera::has('terms', 'de'))->toBeFalse()
        ->and(Nera::has('a', 'fr'))->toBeFalse()
        ->and(Nera::has('a', 'de'))->toBeFalse();
});

it('warns about what is not set up', function () {
    $site = $this->site(['config/app.yaml' => "name: App\n"]);
    config(['nera.guard.authors' => [], 'app.fallback_locale' => 'fr']);

    $status = ($this->status)();
    $warnings = implode("\n", $status['warnings']);

    expect($status['exit'])->toBe(0)
        ->and($status['lang'])->toBe('fr')
        ->and($status['pages'])->toBe([])
        ->and($warnings)->toContain('does not name `lang`')
        ->toContain('the folder pages/ is missing')
        ->toContain('the folder assets/ is missing')
        ->toContain('guard.authors is empty');

    mkdir($site.'/assets');

    expect(implode("\n", ($this->status)()['warnings']))->toContain('public/nera-assets does not link to assets/');
});

it('prints the same as JSON with --json', function () {
    $status = ($this->status)();

    expect(array_keys($status))->toBe(['exit', 'source', 'folders', 'lang', 'pages', 'stacks', 'html', 'commit', 'switched_at', 'ahead', 'static', 'package', 'warnings', 'errors'])
        ->and($status['source'])->toBe('release')
        ->and($status['folders'])->toBe(['pages' => 'docs/pages', 'assets' => 'docs/assets'])
        ->and($status['lang'])->toBe('en')
        ->and($status['pages'])->toBe(['de' => 1, 'en' => 2])
        ->and($status['warnings'])->toBe([])
        ->and($status['errors'])->toBe([]);
});

it('exits with 1 when the configuration is invalid', function (array $files, string $source, string $error) {
    $this->site($files);
    config(['nera.source' => $source]);

    $status = ($this->status)();

    expect($status['exit'])->toBe(1)
        ->and($status['errors'])->toHaveCount(1)
        ->and($status['errors'][0])->toContain($error)
        ->and(Artisan::call('nera:status'))->toBe(1);
})->with([
    'config/app.yaml' => [['config/app.yaml' => "content:\n    pages: /x\n"], 'release', 'config/app.yaml, key `content.pages`'],
    'config/nera.php' => [[], 'live', 'config/nera.php, key `source`'],
]);

describe('source: branch', function () {
    beforeEach(function () {
        unlink($this->site().'/public/nera-assets');
        $this->live();
        $this->host = new FakeHost;
        $this->host->commit([
            'docs/pages/imprint.md' => "# Imprint\n",
            'docs/pages/de/imprint.md' => "---\nlang: de\n---\n# Impressum\n",
            'docs/pages/fr/imprint.md' => "---\nlang: fr\n---\n# Mentions\n",
            'docs/pages/fr/terms.md' => "# In a language folder without its lang\n",
        ]);
    });

    it('exits with 1 when there is no active state (source: branch)', function () {
        $status = ($this->status)();

        expect($status['exit'])->toBe(1)
            ->and($status['errors'])->toHaveCount(1)
            ->and($status['errors'][0])->toContain('no active state')->toContain('nera:sync')
            ->and($status['commit'])->toBeNull()
            ->and($status['switched_at'])->toBeNull()
            // Until then the pages come from the release, and so does the count.
            ->and($status['pages'])->toBe(['de' => 1, 'en' => 2]);
    });

    it('shows the active commit, when it was switched to and the pages of the fetched state', function () {
        $this->travelTo('2026-12-28 12:00:00');
        Artisan::call('nera:sync');

        $status = ($this->status)();

        expect($status['exit'])->toBe(0)
            ->and($status['source'])->toBe('branch')
            ->and($status['commit'])->toBe($this->host->head)
            ->and($status['switched_at'])->toBe('2026-12-28T12:00:00+00:00')
            ->and($status['pages'])->toBe(['de' => 1, 'en' => 2, 'fr' => 1])
            ->and($status['warnings'])->toHaveCount(1)
            ->and($status['warnings'][0])->toContain('docs/pages/fr/terms.md: lies in the folder of a language')
            ->and($status['errors'])->toBe([]);

        Artisan::call('nera:status');

        expect(Artisan::output())->toContain('branch')->toContain($this->host->head)->toContain('2026-12-28T12:00:00+00:00');
    });

    it('shows the distance of the content branch to main (source: branch)', function (string $kind, int $ahead, string $text) {
        config(['nera.host' => $kind]);
        $host = $kind === 'github' ? $this->host : new FakeHost($kind);
        $host->commit(['docs/pages/imprint.md' => "# Imprint\n"]);
        $host->ahead = $ahead;
        Artisan::call('nera:sync');

        expect(($this->status)()['ahead'])->toBe($ahead);

        Artisan::call('nera:status');

        expect(Artisan::output())->toContain($text);
    })->with([['github', 3, '3 commits'], ['github', 0, '0 commits'], ['gitlab', 1, '1 commit']]);

    it('warns when the host does not say how far the content branch is ahead', function () {
        Artisan::call('nera:sync');
        config(['nera.token' => 'another-token']);

        $status = ($this->status)();

        expect($status['exit'])->toBe(0)
            ->and($status['ahead'])->toBeNull()
            ->and(implode("\n", $status['warnings']))->toContain('did not say by how many commits');
    });

    it('exits with 1 and names the key when one of host, repository and token is missing', function (string $key) {
        Artisan::call('nera:sync');
        config(["nera.{$key}" => null]);

        $status = ($this->status)();

        expect($status['exit'])->toBe(1)
            ->and($status['errors'])->toHaveCount(1)
            ->and($status['errors'][0])->toContain("config/nera.php, key `{$key}`")->toContain('the pages come from the release')
            ->and($status['commit'])->toBeNull()
            ->and($status['pages'])->toBe(['de' => 1, 'en' => 2]);
    })->with(['host', 'repository', 'token']);

    it('warns about a link public/nera-assets, which would hide the fetched files', function () {
        Artisan::call('nera:sync');
        symlink('../docs/assets', $this->site().'/public/nera-assets');

        expect(implode("\n", ($this->status)()['warnings']))->toContain('public/nera-assets exists');
    });

    it('reads from the release in a test of the app and says nothing about a state', function () {
        $this->app['env'] = 'testing';
        $commit = (new Repository($this->site()))->commit([]);

        $status = ($this->status)();

        expect($status['exit'])->toBe(0)
            ->and($status['commit'])->toBe($commit)
            ->and($status['pages'])->toBe(['de' => 1, 'en' => 2]);
    });
});
