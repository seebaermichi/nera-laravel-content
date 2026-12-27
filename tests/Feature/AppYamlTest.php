<?php

/*
 * config/app.yaml: the `content` block and `lang`. Open until session 2.
 */

it('reads lang, content.pages and content.assets from config/app.yaml')->todo();
it('uses pages and assets when the block or one of its keys is missing')->todo();
it('uses the fallback locale of the app when lang is missing')->todo();
it('works without a config/app.yaml')->todo();
it('accepts a nested folder like docs/site/pages')->todo();
it('refuses a folder that is absolute, empty, leaves the repository or starts with a dot')->todo();
it('refuses pages and assets that are the same folder or lie inside each other')->todo();
it('names the file and the key when the YAML does not parse')->todo();
