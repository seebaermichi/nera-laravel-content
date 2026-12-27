<?php

namespace NeraStatic\LaravelContent;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use NeraStatic\LaravelContent\Console\InstallCommand;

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

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/nera.php' => config_path('nera.php')], 'nera-config');

            $this->commands([InstallCommand::class]);
        }
    }
}
