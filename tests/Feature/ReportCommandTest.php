<?php

/*
 * php artisan nera:report: the message to Nera Pro. Open until session 3 (the command) and session 8 (after a switch).
 */

it('posts the commit, the source and the branch as JSON to report.url')->todo();
it('signs timestamp and body with report.secret')->todo();
it('reports the commit given as argument')->todo();
it('reports the head of the release when no commit is given')->todo();
it('exits with 0 and says so when report.url is not set')->todo();
it('exits with 1 when Nera Pro does not answer with a 2xx')->todo();
it('exits with 1 when it knows no commit')->todo();
it('reports after every switch (source: branch)')->todo();
