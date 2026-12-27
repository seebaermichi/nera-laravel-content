<?php

/*
 * php artisan nera:install. The asset link is open until session 3.
 */

it('creates the content folder and the asset folder', function () {
    $site = $this->site();

    $this->artisan('nera:install')->assertExitCode(0);

    expect(is_dir($site.'/pages'))->toBeTrue()
        ->and(is_dir($site.'/assets'))->toBeTrue();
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

    $this->artisan('nera:install')->assertExitCode(0);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe("lang: de\ncontent:\n    pages: pages\n    assets: assets\n");
});

it('adds the content block to an existing config/app.yaml and keeps the rest', function (string $yaml, string $expected) {
    $site = $this->site(['config/app.yaml' => $yaml]);

    $this->artisan('nera:install')->assertExitCode(0);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe($expected);
})->with([
    'with a comment' => ["# The app\nname:   'App'   # keep\nlang: fr\n", "# The app\nname:   'App'   # keep\nlang: fr\ncontent:\n    pages: pages\n    assets: assets\n"],
    'without a final line break' => ['lang: fr', "lang: fr\ncontent:\n    pages: pages\n    assets: assets\n"],
    'empty' => ['', "content:\n    pages: pages\n    assets: assets\n"],
]);

it('writes the default folders into a content block that names none', function (string $yaml, string $expected) {
    $site = $this->site(['config/app.yaml' => $yaml]);

    $this->artisan('nera:install')->assertExitCode(0);
    expect(file_get_contents($site.'/config/app.yaml'))->toBe($expected);

    $this->artisan('nera:install')->assertExitCode(0);
    expect(file_get_contents($site.'/config/app.yaml'))->toBe($expected);
})->with([
    'no value' => ["lang: fr\ncontent:\n", "lang: fr\ncontent:\n    pages: pages\n    assets: assets\n"],
    'no value, more below' => ["# mine\ncontent:\nname:  'App'\n", "# mine\ncontent:\n    pages: pages\n    assets: assets\nname:  'App'\n"],
    'no value, a comment' => ["content:   # folders\nlang: fr\n", "content: # folders\n    pages: pages\n    assets: assets\nlang: fr\n"],
    'an empty mapping' => ["lang: fr\ncontent: {}", "lang: fr\ncontent:\n    pages: pages\n    assets: assets"],
    'a tilde' => ["content: ~\n", "content:\n    pages: pages\n    assets: assets\n"],
    'not changed: a flow file' => ["{lang: fr, content: {}}\n", "{lang: fr, content: {}}\n"],
]);

it('leaves an existing content block alone', function () {
    $yaml = "lang: fr\ncontent:   {pages: texts}   # mine\n";
    $site = $this->site(['config/app.yaml' => $yaml]);

    $this->artisan('nera:install')->assertExitCode(0);

    expect(file_get_contents($site.'/config/app.yaml'))->toBe($yaml)
        ->and(is_dir($site.'/texts'))->toBeTrue();
});

it('publishes config/nera.php', function () {
    $site = $this->site();

    $this->artisan('nera:install')->assertExitCode(0);

    expect(file_get_contents($site.'/config/nera.php'))->toBe(file_get_contents(__DIR__.'/../../config/nera.php'))
        ->and(require $site.'/config/nera.php')->toHaveKeys(['source', 'html', 'cache', 'guard', 'report']);
});

it('keeps an existing config/nera.php unless --force is given', function () {
    $site = $this->site(['config/nera.php' => "<?php return ['html' => ['a']];\n"]);

    $this->artisan('nera:install')->assertExitCode(0);
    expect(file_get_contents($site.'/config/nera.php'))->toBe("<?php return ['html' => ['a']];\n");

    $this->artisan('nera:install', ['--force' => true])->assertExitCode(0);
    expect(file_get_contents($site.'/config/nera.php'))->toBe(file_get_contents(__DIR__.'/../../config/nera.php'));
});

it('links the asset folder to public/nera-assets when the source is the release')->todo();

it('changes nothing on a second run and exits with 0', function () {
    $site = $this->site(['config/app.yaml' => "# mine\nlang: fr\n"]);

    $this->artisan('nera:install')->assertExitCode(0);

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

it('exits with 1 when public/nera-assets exists and is not its link')->todo();
