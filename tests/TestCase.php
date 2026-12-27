<?php

namespace NeraStatic\LaravelContent\Tests;

use NeraStatic\LaravelContent\Facades\Nera;
use NeraStatic\LaravelContent\NeraContentServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [NeraContentServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Nera' => Nera::class];
    }
}
