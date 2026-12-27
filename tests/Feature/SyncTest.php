<?php

/*
 * The live way: nera:sync and the active state. Open until session 8.
 */

it('fetches the content folder and the asset folder at the commit and stores them on the disk')->todo();
it('stores only Markdown from the content folder and allowed file types from the asset folder')->todo();
it('switches only when everything is there and clears the render cache')->todo();
it('keeps the old state when something fails')->todo();
it('reads from the release when there is no state at all')->todo();
it('does nothing when the commit is already active')->todo();
it('fetches the head of the branch with nera:sync and exits with 0')->todo();
it('exits with 1 when nera:sync fails')->todo();
it('exits with 0 and says so when the source is the release')->todo();
it('never stores a path that leaves its folder')->todo();
it('serves assets of the active state under /nera-assets')->todo();
