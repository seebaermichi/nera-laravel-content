<?php

namespace NeraStatic\LaravelContent\Http\Controllers;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use NeraStatic\LaravelContent\Nera;

/**
 * Behind `Route::neraPages()`: a page of the content folder in a layout of
 * the app.
 *
 * @internal
 */
final class PagesController
{
    /** The key of the route action that holds the name of the layout. */
    public const LAYOUT = 'nera_layout';

    public function __invoke(Request $request, Nera $nera, Factory $views): View
    {
        /** @var Route $route */
        $route = $request->route();

        // By name: a prefix may have parameters of its own.
        $name = $route->parameter('page');
        $page = $nera->page(is_string($name) ? $name : 'index');

        return $views->make($route->getAction(self::LAYOUT), ['page' => $page]);
    }
}
