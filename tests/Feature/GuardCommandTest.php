<?php

/*
 * php artisan nera:guard. Open until session 3 (rule 1) and session 8 (rule 2).
 */

it('passes a Nera Pro commit that changes Markdown in the content folder')->todo();
it('passes a Nera Pro commit that adds an allowed file to the asset folder')->todo();
it('fails when a Nera Pro commit touches a file outside both folders')->todo();
it('fails when a Nera Pro commit touches config/app.yaml')->todo();
it('fails when a Nera Pro commit adds a file that is not Markdown to the content folder')->todo();
it('fails when a Nera Pro commit adds a file type that is not allowed to the asset folder')->todo();
it('fails when a Nera Pro commit renames a file out of the content folder')->todo();
it('knows a Nera Pro commit by the author or committer address in guard.authors')->todo();
it('knows a Nera Pro commit by the line in its message')->todo();
it('passes any commit of somebody else')->todo();
it('reads the folders from config/app.yaml as it was before the commit')->todo();
it('names every commit and path it refuses and exits with 1')->todo();
it('exits with 2 when a revision is unknown or there is no repository')->todo();
it('fails on main when a changed content file differs from the content branch (source: branch)')->todo();
it('passes on main when every changed content file equals the content branch (source: branch)')->todo();
it('exits with 2 when the content branch is not known locally (source: branch)')->todo();
