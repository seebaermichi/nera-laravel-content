<?php

use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\Tests\Support\Bytes;

/*
 * Images and the asset folder.
 */

/**
 * A PNG of a size: the header is all that is read of it.
 */
function png(int $width, int $height): string
{
    return "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNC5', $width, $height, 8, 2, 0, 0, 0).pack('N', 0);
}

/**
 * A JPEG of a size, with an EXIF orientation.
 */
function jpeg(int $width, int $height, int $orientation): string
{
    $exif = "Exif\0\0MM\0*".pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);
    $frame = pack('CnnC', 8, $height, $width, 1).pack('C3', 1, 0x11, 0);

    return "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif."\xFF\xC0".pack('n', strlen($frame) + 2).$frame
        ."\xFF\xDA".pack('n', 8)."\x01\x01\0\0\x3F\0\0\xFF\xD9";
}

beforeEach(function () {
    config(['nera.cache' => false]);
    $this->site([
        'assets/img/photo.png' => png(1600, 900),
        'assets/img/ä photo.PNG' => png(20, 10),
        'assets/img/broken.png' => Bytes::PNG.'cut off',
        'assets/img/script.png' => '<?php echo "no image";',
        'assets/img/logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>',
        'assets/img/page.html' => 'no',
        'assets/.hidden/photo.png' => png(1, 1),
        'public/images/hero.png' => png(3, 2),
        'secret.png' => png(1, 1),
    ]);

    $this->render = function (string $markdown): string {
        $this->site(['pages/page.md' => $markdown]);
        clearstatcache();

        return Nera::page('page')->html();
    };
});

it('puts /nera-assets before the address of an image that exists in the asset folder', function () {
    expect(($this->render)('![A photo](/img/photo.png "Title")'))
        ->toBe('<p><img src="/nera-assets/img/photo.png" alt="A photo" title="Title" width="1600" height="900" loading="lazy"></p>'."\n")
        ->and(($this->render)('![](</img/ä photo.PNG?v=1&w=2#x>)'))
        ->toBe('<p><img src="/nera-assets/img/%C3%A4%20photo.PNG?v=1&amp;w=2#x" alt="" width="20" height="10" loading="lazy"></p>'."\n");
});

it('takes the asset folder config/app.yaml names', function () {
    $this->site(['config/app.yaml' => "content:\n    assets: docs/media\n", 'docs/media/a.png' => png(4, 3)]);

    expect(($this->render)('![](/a.png) ![](/img/photo.png)'))
        ->toBe('<p><img src="/nera-assets/a.png" alt="" width="4" height="3" loading="lazy"> <img src="/img/photo.png" alt=""></p>'."\n");
});

it('leaves the address of an image alone that is not in the asset folder', function (string $src) {
    expect(($this->render)("![x](<{$src}>)"))->toBe("<p><img src=\"{$src}\" alt=\"x\"></p>\n");
})->with(['/images/hero.png', '/img/missing.png', 'img/photo.png', '/img', '/../secret.png', '/img/../../secret.png', '/%2e%2e/secret.png', '/.hidden/photo.png']);

it('leaves an image alone whose file lies outside the asset folder behind a link', function () {
    symlink('../../secret.png', $this->site().'/assets/img/link.png');

    expect(($this->render)('![x](/img/link.png)'))->toBe("<p><img src=\"/img/link.png\" alt=\"x\"></p>\n");
});

it('leaves an absolute address alone', function (string $src) {
    expect(($this->render)("![x]({$src})"))->toBe("<p><img src=\"{$src}\" alt=\"x\"></p>\n");
})->with(['https://example.com/img/photo.png', '//img/photo.png']);

it('leaves an image alone that is not what its name says', function () {
    expect(($this->render)('![x](/img/script.png)'))->toBe("<p><img src=\"/img/script.png\" alt=\"x\"></p>\n");
});

it('gives an image whose address has /nera-assets already the same, without a second one', function () {
    expect(($this->render)('![A photo](/nera-assets/img/photo.png "Title")'))
        ->toBe('<p><img src="/nera-assets/img/photo.png" alt="A photo" title="Title" width="1600" height="900" loading="lazy"></p>'."\n")
        ->and(($this->render)('![](/nera-assets/img/%C3%A4%20photo.PNG?v=1#x)'))
        ->toBe('<p><img src="/nera-assets/img/%C3%A4%20photo.PNG?v=1#x" alt="" width="20" height="10" loading="lazy"></p>'."\n")
        // No file of the asset folder, or no address below it.
        ->and(($this->render)('![](/nera-assets/img/gone.png) ![](/nera-assets/../img/photo.png) ![](/nera-assets-old/img/photo.png)'))
        ->toBe('<p><img src="/nera-assets/img/gone.png" alt=""> <img src="/nera-assets/../img/photo.png" alt=""> <img src="/nera-assets-old/img/photo.png" alt=""></p>'."\n");
});

it('adds width, height and loading="lazy" to an image from the asset folder', function () {
    expect(($this->render)("![](/img/photo.png)\n\nText ![](/img/broken.png)"))->toBe(
        '<p><img src="/nera-assets/img/photo.png" alt="" width="1600" height="900" loading="lazy"></p>'."\n"
        .'<p>Text <img src="/nera-assets/img/broken.png" alt="" loading="lazy"></p>'."\n",
    );
});

it('gives a photo that is stored on its side the size it is shown in', function (int $orientation, string $size) {
    $this->site(['assets/img/photo.jpg' => jpeg(400, 300, $orientation)]);

    expect(($this->render)('![](/img/photo.jpg)'))->toContain($size);
})->with([[1, 'width="400" height="300"'], [3, 'width="400" height="300"'], [6, 'width="300" height="400"'], [8, 'width="300" height="400"']])
    ->skip(! function_exists('exif_read_data'), 'needs ext-exif');

it('treats a raw img of an allowed list the same way', function () {
    config(['nera.html' => ['img', 'picture']]);

    expect(($this->render)('<picture class="hero"><img alt="x src=" class="wide" src="/img/photo.png"></picture>'))
        ->toContain('src="/nera-assets/img/photo.png" width="1600" height="900" loading="lazy" />')
        ->toContain('class="wide"');
});

it('keeps what a raw img says itself and completes the other side in proportion', function (string $given, string $expected) {
    config(['nera.html' => ['img']]);

    expect(($this->render)("<img src=\"/img/photo.png\" {$given}>"))->toContain($expected);
})->with([
    'both' => ['width="1" height="2" loading="eager"', 'width="1" height="2" loading="eager" />'],
    'width' => ['width="800"', 'width="800" height="450" loading="lazy" />'],
    'height' => ['height="90"', 'height="90" width="160" loading="lazy" />'],
    'no number' => ['width="50%"', 'width="50%" loading="lazy" />'],
]);

it('changes no text that only looks like an image', function () {
    expect(($this->render)('`<img src="/img/photo.png">`'))
        ->toBe("<p><code>&lt;img src=&quot;/img/photo.png&quot;&gt;</code></p>\n");
});

it('shows an image that was added or replaced after the page was cached', function () {
    config(['cache.default' => 'array', 'nera.cache' => null]);
    $html = ($this->render)('![](/img/new.png)');

    expect($html)->toContain('src="/img/new.png"');

    $this->site(['assets/img/new.png' => png(2, 1)]);
    expect(Nera::page('page')->html())->toContain('src="/nera-assets/img/new.png" alt="" width="2" height="1"');

    $this->site(['assets/img/new.png' => png(5, 4)]);
    expect(Nera::page('page')->html())->toContain('width="5" height="4"');
});

it('serves only the allowed file types from the asset folder', function (string $file) {
    expect(($this->render)("![x](/img/{$file})"))->toBe("<p><img src=\"/img/{$file}\" alt=\"x\"></p>\n");
})->with(['logo.svg', 'page.html']);

it('knows the allowed file types as one list', function () {
    expect(Assets::EXTENSIONS)->toBe(['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf'])
        ->and(Assets::allowed('a/b.JPG'))->toBeTrue()
        ->and(Assets::allowed('a.jpg.php'))->toBeFalse()
        ->and(Assets::allowed('jpg'))->toBeFalse()
        ->and(Assets::allowed('a.svg'))->toBeFalse();
});
