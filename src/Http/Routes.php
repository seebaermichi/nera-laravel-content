<?php

namespace NeraStatic\LaravelContent\Http;

use Illuminate\Routing\Router;
use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Http\Controllers\AssetController;
use NeraStatic\LaravelContent\Http\Controllers\WebhookController;

/**
 * The two routes of the live way. Outside of the `web` group: no session,
 * no CSRF token.
 *
 * @internal
 */
final class Routes
{
    public static function register(Router $router): void
    {
        $router->post('nera/webhook', [
            'uses' => '\\'.WebhookController::class,
            'as' => 'nera.webhook',
            'middleware' => 'throttle:60,1',
        ]);

        // In the release the web server delivers the asset folder over a
        // link. The live way has no link: its files lie on the disk.
        $router->get(Assets::LINK.'/{path}', [
            'uses' => '\\'.AssetController::class,
            'as' => 'nera.assets',
        ])->where('path', '.*');
    }
}
