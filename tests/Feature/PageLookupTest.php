<?php

/*
 * From locale and page name to a file. Open until session 2.
 */

it('finds a page of the default language directly in the content folder')->todo();
it('finds a page of another language in the folder named like the locale')->todo();
it('finds a page in a folder named like a locale with a region (de_AT)')->todo();
it('finds a page in a subfolder (legal/terms)')->todo();
it('does not fall back to the default language when the page is missing in a language')->todo();
it('is no page when the file in a language folder does not name that language in lang')->todo();
it('is no page in the default language when the name leads into a language folder (de/imprint)')->todo();
it('is no page when the name holds .., a backslash, a null byte, an empty segment or a leading dot')->todo();
it('is no page when the name ends in .md or the file has another extension')->todo();
it('is no page when a symbolic link leads out of the content folder')->todo();
it('answers a missing page with a 404')->todo();
