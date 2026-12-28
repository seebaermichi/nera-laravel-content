<?php

namespace NeraStatic\LaravelContent\Http\Controllers;

use Illuminate\Filesystem\FilesystemAdapter;
use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Images;
use NeraStatic\LaravelContent\Live\Store;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Path;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * `GET /nera-assets/{path}` in the live way: a file of the asset folder from
 * the active state, and from the release as long as there is none.
 *
 * @internal
 */
final class AssetController
{
    public function __invoke(Nera $nera, string $path): Response
    {
        $type = Assets::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;

        if ($type === null || ! Path::valid($path) || ! Assets::allowed($path)) {
            throw new NotFoundHttpException;
        }

        $headers = [
            // By the ending: what is stored or lies in the release starts as that type does.
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
        ];

        $active = $nera->active();

        if ($active === null) {
            $file = Images::file(base_path($nera->appYaml()->assets), $path) ?? throw new NotFoundHttpException;

            return response()->file($file, $headers);
        }

        $store = $nera->store();
        $stored = $store->path($active['commit'], Store::ASSETS, $path);

        try {
            if (! $store->disk->exists($stored)) {
                throw new NotFoundHttpException;
            }

            /** @var FilesystemAdapter $disk */
            $disk = $store->disk;

            return $disk->response($stored, null, $headers);
        } catch (NotFoundHttpException $e) {
            throw $e;
        } catch (Throwable) {
            throw new NotFoundHttpException;
        }
    }
}
