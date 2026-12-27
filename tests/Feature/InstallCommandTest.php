<?php

/*
 * php artisan nera:install. Open until session 2 (folders, files) and session 3 (the asset link).
 */

it('creates the content folder and the asset folder')->todo();
it('writes config/app.yaml with lang from the locale of the app and the content block')->todo();
it('adds the content block to an existing config/app.yaml and keeps the rest')->todo();
it('leaves an existing content block alone')->todo();
it('publishes config/nera.php')->todo();
it('links the asset folder to public/nera-assets when the source is the release')->todo();
it('changes nothing on a second run and exits with 0')->todo();
it('exits with 1 when public/nera-assets exists and is not its link')->todo();
