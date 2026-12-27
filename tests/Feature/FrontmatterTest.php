<?php

/*
 * Frontmatter as Nera splits it; the collection is compared in MarkdownParityTest. Open until session 2.
 */

it('returns an empty meta and the whole text for a file without frontmatter')->todo();
it('takes the rest of the file as frontmatter when the closing line is missing')->todo();
it('does not read ---- or an indented --- as a fence')->todo();
it('reads an unquoted date as a date')->todo();
it('returns an empty meta and still renders the body when the YAML does not parse')->todo();
