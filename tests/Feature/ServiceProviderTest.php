<?php

use NeraStatic\LaravelContent\NeraContentServiceProvider;

it('loads the service provider', function () {
    expect(app()->getLoadedProviders())->toHaveKey(NeraContentServiceProvider::class);
});
