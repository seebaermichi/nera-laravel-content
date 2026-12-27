<?php

return [

    // Where the pages come from: `release` (the files of the deploy) or
    // `branch` (the content branch, fetched live).
    'source' => env('NERA_SOURCE', 'release'),

    // Only for `source: branch`.
    'host' => env('NERA_HOST'),
    'repository' => env('NERA_REPOSITORY'),
    'branch' => env('NERA_BRANCH', 'content'),
    'token' => env('NERA_TOKEN'),
    'webhook_secret' => env('NERA_WEBHOOK_SECRET'),
    'disk' => env('NERA_DISK', 'local'),

    // A cache store by name; null is the default store, false turns the
    // render cache off.
    'cache' => env('NERA_CACHE'),

    // Raw HTML elements a page may hold, like ['a', 'br']. Empty: none.
    'html' => [],

    'guard' => [
        'authors' => [],
    ],

    'report' => [
        'url' => env('NERA_REPORT_URL'),
        'secret' => env('NERA_REPORT_SECRET'),
    ],

];
