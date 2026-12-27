<?php

namespace NeraStatic\LaravelContent\Facades;

use Illuminate\Support\Facades\Facade;

class Nera extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \NeraStatic\LaravelContent\Nera::class;
    }
}
