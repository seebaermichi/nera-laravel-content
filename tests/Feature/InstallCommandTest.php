<?php

use Illuminate\Testing\PendingCommand;
use NeraStatic\LaravelContent\Tests\Support\Repository;

/*
 * php artisan nera:install.
 */

const BLOCK = "content:\n    pages: pages\n    assets: assets\n";
const LANGUAGE = 'What is the default language of the content?';
const PAGES = 'Where do the pages live?';
const ASSETS = 'Where do images and documents live?';

/**
 * Runs the command and answers the questions named, in this order, with
 * their defaults; any other question fails the test.
 *
 * @param  list<string>  $questions
 * @param  array<string, mixed>  $arguments
 */
function install(array $questions = [LANGUAGE, PAGES, ASSETS], array $arguments = []): PendingCommand
{
    $command = test()->artisan('nera:install', $arguments);

    foreach ($questions as $question) {
        $command->expectsQuestion($question, [LANGUAGE => config('app.locale'), PAGES => 'pages', ASSETS => 'assets'][$question]);
    }

    return $command;
}

it('creates the content folder and the asset folder', function () {
    $site = $this->site();

    install()->assertExitCode(0);

    expect(is_dir($site.'/pages'))->toBeTrue()
        ->and(is_dir($site.'/assets'))->toBeTrue();
});

it('puts a .gitkeep into a folder that is empty, so Git takes it along and the link leads somewhere after a deploy', function () {
    $site = $this->site(['docs/pages/imprint.md' => "# Imprint\n", 'config/app.yaml' => "lang: en\ncontent:\n    pages: docs/pages\n    assets: docs/assets\n"]);
    mkdir($site.'/docs/assets');

    $this->artisan('nera:install')->assertExitCode(0);

    expect(file_get_contents($site.'/docs/assets/.gitkeep'))->toBe('')
        ->and(file_exists($site.'/docs/pages/.gitkeep'))->toBeFalse()
        ->and(readlink($site.'/public/nera-assets'))->toBe('../docs/assets');

    // Git knows the asset folder now.
    $repository = new Repository($site);
    $repository->git('add', '--all');

    expect($repository->git('ls-files', 'docs/assets', 'public/nera-assets'))->toBe("docs/assets/.gitkeep\npublic/nera-assets");

    // Nothing more on a second run, and nothing when a file has arrived.
    file_put_contents($site.'/docs/assets/a.png', 'x');
    unlink($site.'/docs/assets/.gitkeep');
    $this->artisan('nera:install')->assertExitCode(0);

    expect(file_exists($site.'/docs/assets/.gitkeep'))->toBeFalse();
});

it('creates the folders an existing config/app.yaml names', function () {
    $site = $this->site(['config/app.yaml' => "lang: de\ncontent:\n    pages: docs/site/pages\n    assets: docs/site/assets\n"]);

    $this->artisan('nera:install')->assertExitCode(0);

    expect(is_dir($site.'/docs/site/pages'))->toBeTrue()
        ->and(is_dir($site.'/docs/site/assets'))->toBeTrue()
        ->and(is_dir($site.'/pages'))->toBeFalse();
});

it('writes config/app.yaml with lang from the locale of the app and the content block', function () {
    $site = $this->site();
    config(['app.locale' => 'de']);

    install()->assertExitCode(0);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe("lang: de\n".BLOCK);
});

it('asks for the language and the two folders and writes the answers', function () {
    $site = $this->site();

    $this->artisan('nera:install')
        ->expectsQuestion(LANGUAGE, 'de_AT')
        ->expectsQuestion(PAGES, 'docs/pages')
        ->expectsQuestion(ASSETS, 'docs/media files')
        ->assertExitCode(0);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe("lang: de_AT\ncontent:\n    pages: docs/pages\n    assets: 'docs/media files'\n")
        ->and(is_dir($site.'/docs/pages'))->toBeTrue()
        ->and(is_dir($site.'/docs/media files'))->toBeTrue();
});

it('asks only for what config/app.yaml does not hold', function () {
    $site = $this->site(['config/app.yaml' => "lang: fr\ncontent:\n    pages: texts\n"]);

    $this->artisan('nera:install')->expectsQuestion(ASSETS, 'media')->assertExitCode(0);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe("lang: fr\ncontent:\n    assets: media\n    pages: texts\n");
});

it('completes an existing config/app.yaml and keeps every line of it', function (string $yaml, string $expected, array $questions) {
    $site = $this->site(['config/app.yaml' => $yaml]);

    install($questions)->assertExitCode(0);
    expect(file_get_contents($site.'/config/app.yaml'))->toBe($expected);

    install([])->assertExitCode(0);
    expect(file_get_contents($site.'/config/app.yaml'))->toBe($expected);
})->with([
    'no block' => ["# The app\nname:   'App'   # keep\nlang: fr\n", "# The app\nname:   'App'   # keep\nlang: fr\n".BLOCK, [PAGES, ASSETS]],
    'no block, no final line break' => ['lang: fr', "lang: fr\n".BLOCK, [PAGES, ASSETS]],
    'empty file' => ['', "lang: en\n".BLOCK, [LANGUAGE, PAGES, ASSETS]],
    'no lang, no block' => ["name: App\n", "name: App\nlang: en\n".BLOCK, [LANGUAGE, PAGES, ASSETS]],
    'no lang' => ["# mine\ncontent:\n  pages: texts\n  assets: media\n", "# mine\ncontent:\n  pages: texts\n  assets: media\nlang: en\n", [LANGUAGE]],
    'block without a value' => ["lang: fr\ncontent:\n", "lang: fr\n".BLOCK, [PAGES, ASSETS]],
    'block without a value, more below' => ["lang: fr\ncontent:\nname:  'App'\n", "lang: fr\n".BLOCK."name:  'App'\n", [PAGES, ASSETS]],
    'block without a value, a comment' => ["content:   # folders\nlang: fr\n", "content: # folders\n    pages: pages\n    assets: assets\nlang: fr\n", [PAGES, ASSETS]],
    'an empty mapping' => ["lang: fr\ncontent: {}", "lang: fr\ncontent:\n    pages: pages\n    assets: assets", [PAGES, ASSETS]],
    'a tilde' => ["lang: fr\ncontent: ~\n", "lang: fr\n".BLOCK, [PAGES, ASSETS]],
    'only pages' => ["lang: fr\ncontent:\n  # mine\n  pages: texts   # keep\n", "lang: fr\ncontent:\n  assets: assets\n  # mine\n  pages: texts   # keep\n", [ASSETS]],
    'only assets, tabs of four' => ["lang: fr\ncontent:\n    assets: media\nname: App\n", "lang: fr\ncontent:\n    pages: pages\n    assets: media\nname: App\n", [PAGES]],
    'nothing at all missing' => ["lang: fr\ncontent:   {pages: texts, assets: media}   # mine\n", "lang: fr\ncontent:   {pages: texts, assets: media}   # mine\n", []],
]);

it('exits with 1, changes nothing and names the lines when it cannot add to the file safely', function (string $yaml, array $questions) {
    $site = $this->site(['config/app.yaml' => $yaml]);

    install($questions)
        ->expectsOutputToContain('Add to it by hand')
        ->assertExitCode(1);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe($yaml)
        ->and(file_exists($site.'/config/nera.php'))->toBeFalse();
})->with([
    'a flow file' => ["{name: App}\n", [LANGUAGE, PAGES, ASSETS]],
    'a flow block with one folder' => ["lang: fr\ncontent: {pages: texts}\n", [ASSETS]],
]);

// In a terminal the prompt asks again; in a test Laravel ends the command instead.
it('refuses an answer that is no folder or lies inside the other folder', function (string $answer) {
    $yaml = "lang: fr\ncontent:\n    pages: texts\n";
    $site = $this->site(['config/app.yaml' => $yaml]);

    $this->artisan('nera:install')->expectsQuestion(ASSETS, $answer)->assertExitCode(1);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe($yaml);
})->with(['../media', '/media', '.media', 'texts', 'texts/media', '']);

it('refuses a language that is no single folder name', function (string $answer) {
    $site = $this->site();

    $this->artisan('nera:install')->expectsQuestion(LANGUAGE, $answer)->assertExitCode(1);

    expect(file_exists($site.'/config/app.yaml'))->toBeFalse();
})->with(['de/at', '../de', '.de', '']);

it('publishes config/nera.php', function () {
    $site = $this->site();

    install()->assertExitCode(0);

    expect(file_get_contents($site.'/config/nera.php'))->toBe(file_get_contents(__DIR__.'/../../config/nera.php'))
        ->and(require $site.'/config/nera.php')->toHaveKeys(['source', 'html', 'cache', 'guard', 'report']);
});

it('keeps an existing config/nera.php unless --force is given', function () {
    $site = $this->site(['config/nera.php' => "<?php return ['html' => ['a']];\n"]);

    install()->assertExitCode(0);
    expect(file_get_contents($site.'/config/nera.php'))->toBe("<?php return ['html' => ['a']];\n");

    install([], ['--force' => true])->assertExitCode(0);
    expect(file_get_contents($site.'/config/nera.php'))->toBe(file_get_contents(__DIR__.'/../../config/nera.php'));
});

it('links the asset folder to public/nera-assets when the source is the release', function (string $assets, string $target) {
    $site = $this->site([
        'config/app.yaml' => "lang: en\ncontent:\n    pages: pages\n    assets: {$assets}\n",
        $assets.'/img/a.txt' => 'an asset',
    ]);

    $this->artisan('nera:install')->assertExitCode(0);

    // Relative, so the link holds in every release it is committed to.
    expect(readlink($site.'/public/nera-assets'))->toBe($target)
        ->and(file_get_contents($site.'/public/nera-assets/img/a.txt'))->toBe('an asset');

    $this->artisan('nera:install')->assertExitCode(0);

    expect(readlink($site.'/public/nera-assets'))->toBe($target);
})->with([['assets', '../assets'], ['docs/media files', '../docs/media files']]);

it('creates no link when the source is the branch', function () {
    $site = $this->site();
    config(['nera.source' => 'branch']);

    install()->assertExitCode(0);

    expect(is_link($site.'/public/nera-assets'))->toBeFalse();
});

it('changes nothing on a second run, asks nothing and exits with 0', function () {
    $site = $this->site(['config/app.yaml' => "# mine\nname: App\n"]);

    install()->assertExitCode(0);

    $before = [file_get_contents($site.'/config/app.yaml'), file_get_contents($site.'/config/nera.php')];
    file_put_contents($site.'/pages/imprint.md', "# Imprint\n");

    $this->artisan('nera:install')->assertExitCode(0);

    expect([file_get_contents($site.'/config/app.yaml'), file_get_contents($site.'/config/nera.php')])->toBe($before)
        ->and(file_get_contents($site.'/pages/imprint.md'))->toBe("# Imprint\n");
});

it('exits with 1 and writes nothing when config/app.yaml is not valid', function () {
    $yaml = "content:\n    pages: ../outside\n";
    $site = $this->site(['config/app.yaml' => $yaml]);

    $this->artisan('nera:install')->assertExitCode(1);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe($yaml)
        ->and(file_exists($site.'/config/nera.php'))->toBeFalse()
        ->and(is_dir(dirname($site).'/outside'))->toBeFalse();
});

it('exits with 1 when public/nera-assets exists and is not its link', function (Closure $occupy) {
    $site = $this->site(['public/index.php' => '', 'other/a.txt' => 'other']);
    $occupy($site.'/public/nera-assets');

    install()->expectsOutputToContain('is not the link')->assertExitCode(1);

    expect(realpath($site.'/public/nera-assets'))->not->toBe($site.'/assets');
})->with([
    'a folder' => [fn (string $path) => mkdir($path)],
    'a file' => [fn (string $path) => touch($path)],
    'a link elsewhere' => [fn (string $path) => symlink('../other', $path)],
    'a link to nothing' => [fn (string $path) => symlink('../nothing', $path)],
]);
