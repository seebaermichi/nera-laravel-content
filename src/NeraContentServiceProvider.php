<?php

namespace NeraStatic\LaravelContent;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use NeraStatic\LaravelContent\Console\GuardCommand;
use NeraStatic\LaravelContent\Console\InstallCommand;
use NeraStatic\LaravelContent\Console\ReportCommand;
use NeraStatic\LaravelContent\Console\StatusCommand;
use NeraStatic\LaravelContent\Http\Controllers\PagesController;

class NeraContentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nera.php', 'nera');

        $this->app->singleton(Nera::class, fn ($app): Nera => new Nera($app));
    }

    public function boot(): void
    {
        Blade::componentNamespace('NeraStatic\\LaravelContent\\View\\Components', 'nera');

        Router::macro('neraPages', function (string $prefix, string $layout): Route {
            /** @var Router $this */
            // The leading backslash keeps the namespace of a route group away.
            return $this->get(rtrim($prefix, '/').'/{page?}', [
                'uses' => '\\'.PagesController::class,
                PagesController::LAYOUT => $layout,
            ])->where('page', '.*');
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/nera.php' => config_path('nera.php')], 'nera-config');

            $this->commands([GuardCommand::class, InstallCommand::class, ReportCommand::class, StatusCommand::class]);
        }
    }
}
