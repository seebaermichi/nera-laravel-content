# Nera content for Laravel

[![Test](https://github.com/seebaermichi/nera-laravel-content/actions/workflows/tests.yml/badge.svg)](https://github.com/seebaermichi/nera-laravel-content/actions/workflows/tests.yml)
[![Packagist version](https://img.shields.io/packagist/v/nera-static/laravel-content)](https://packagist.org/packages/nera-static/laravel-content)

Render the Markdown pages of your Laravel app from the repository and edit them in Nera Pro.

The imprint, the privacy policy or an "About us" page is content, not code. With this package it lives as Markdown in the repository of your app and is shown in your own Blade layout. Nera Pro can connect to the repository and edit the files; saving is a commit. The package works without Nera Pro too.

-   [Requirements](#requirements)
-   [Installation](#installation)
-   [The simple way, start to finish](#the-simple-way-start-to-finish)
-   [Pages](#pages)
-   [Languages](#languages)
-   [One route for all pages](#one-route-for-all-pages)
-   [Images and documents](#images-and-documents)
-   [Raw HTML](#raw-html)
-   [Checking a deploy: `nera:guard`](#checking-a-deploy-neraguard)
-   [Telling Nera Pro what is live: `nera:report`](#telling-nera-pro-what-is-live-nerareport)
-   [Commands](#commands)
-   [Configuration](#configuration)
-   [Limits](#limits)

## Requirements

-   PHP 8.2 or higher
-   Laravel 12 or 13
-   The app lies at the root of its Git repository.

## Installation

```bash
composer require nera-static/laravel-content
php artisan nera:install
```

`nera:install` asks for the default language and the two folders, and then

-   writes them to `config/app.yaml`,
-   creates the content folder (`pages/`) and the asset folder (`assets/`),
-   publishes `config/nera.php`,
-   links `public/nera-assets` to the asset folder.

Commit all of it, **the link included**: its target is relative, so every deploy has it without another step. A second run changes nothing. `--no-interaction` takes the defaults.

```yaml
# config/app.yaml
lang: en
content:
    pages: pages
    assets: assets
```

## The simple way, start to finish

Nera Pro writes to your main branch, your deploy brings the content to the server, and the app reads it from there.

**1. Install the package** as above.

**2. Write the page**, `pages/imprint.md`:

```markdown
---
title: Imprint
description: Who is responsible for this site.
---

# Imprint

Example Ltd, 1 Example Street, Exampletown
```

**3. Show it** in a view of your app. This is `resources/views/imprint.blade.php` with a layout component that takes a title:

```blade
<x-app-layout :title="Nera::page('imprint')->meta('title')">
    <x-nera::content page="imprint" />
</x-app-layout>
```

```php
Route::view('/imprint', 'imprint');
```

Or let [one route](#one-route-for-all-pages) show every page.

**4. Look at the result** and at what the package knows:

```bash
php artisan nera:status
```

**5. Protect the deploy** with [`nera:guard`](#checking-a-deploy-neraguard).

**6. Commit, push, deploy.** Connect the repository in Nera Pro; the `content` block in `config/app.yaml` tells it that this is a content project. From now on a text is changed there, and it is live after the next deploy.

## Pages

A page is a file that ends in `.md` in the content folder. Its name is the path without the ending: `pages/legal/terms.md` is `legal/terms`. Files and folders that start with a dot are no pages.

```blade
<x-nera::content page="legal/terms" />
<x-nera::content page="legal/terms" locale="de" />
```

The component prints the HTML of the page, without an element around it. A page that does not exist is a 404.

In PHP, for example for Inertia or an API:

```php
use NeraStatic\LaravelContent\Facades\Nera;

$page = Nera::page('imprint');          // in the current locale, or a 404
$page = Nera::page('imprint', 'de');

$page->html();                          // the rendered text
$page->meta('title');                   // a value of the frontmatter
$page->meta('updated', $default);       // a date is a DateTimeImmutable
$page->meta();                          // all of it

Nera::has('imprint', 'de');             // whether the page exists
```

The package renders Markdown the way Nera does, whatever Markdown settings your app has. Rendered text is cached until the file changes.

Blade in a page is never executed. If Vue is mounted on the part of the layout that holds the page, put `v-pre` on the element around it: Vue would evaluate `{{ … }}` in the text.

## Languages

Pages of the default language (`lang` in `config/app.yaml`) lie directly in the content folder. Every other language has a folder named exactly like the locale of the app, **and every file in it says so in its frontmatter**:

```
pages/
    imprint.md
    de/
        imprint.md        lang: de
    de_AT/
        imprint.md        lang: de_AT
```

```markdown
---
lang: de
title: Impressum
---
```

The same file name in two languages is the same page. The package takes the language from `app()->getLocale()`, so set the locale as you do for the rest of the app.

A page that is missing in a language is a 404 there; there is no silent fallback to the default language. Use `Nera::has()` to show a link only where the page exists. `nera:status` names files whose `lang` does not fit their folder.

## One route for all pages

```php
// routes/web.php
Route::neraPages('/info', layout: 'layouts.content')->name('info');
```

This serves every page of the content folder under `/info`: `/info/imprint`, `/info/legal/terms`, and `pages/index.md` under `/info` itself. A page that is added later needs no new code. Without this route, a new page is in the repository but has no address.

The layout is a view of your app. It gets the page as `$page`:

```blade
{{-- resources/views/layouts/content.blade.php --}}
<x-app-layout :title="$page->meta('title')" :description="$page->meta('description')">
    {!! $page->html() !!}
</x-app-layout>
```

`Route::neraPages()` returns a normal route: add middleware, and a name if you need one. The locale is the one of the app at the moment of the request, so a middleware may set it, also from the prefix:

```php
Route::neraPages('/{locale}/info', layout: 'layouts.content')
    ->whereIn('locale', ['en', 'de'])
    ->middleware(SetLocale::class);
```

With the prefix `/`, the route matches every address. Register it last then.

## Images and documents

Put images and PDF files into the asset folder and write their path from there, with a leading slash:

```markdown
![Our garden](/img/garden.jpg)
```

If `assets/img/garden.jpg` exists, the page shows it from `/nera-assets/img/garden.jpg`, with its `width` and `height` and `loading="lazy"`. Any other address stays as it is, so `/images/hero.png` still means the `public/` folder of your app.

Add `max-width: 100%; height: auto` for images to your CSS, so a large one shrinks with the page.

A link is never rewritten. To link to a document in the asset folder, write its full address: `[Terms](/nera-assets/terms.pdf)`.

Allowed file types are `jpg`, `jpeg`, `png`, `gif`, `webp`, `avif` and `pdf`. SVG is not: it can hold a script that would run on the domain of your app. The package leaves an image of another type alone, but **the web server delivers whatever lies in the linked folder**. `nera:guard` checks what Nera Pro puts there; what you commit yourself is up to you.

## Raw HTML

HTML in a Markdown file is removed by default. A `<script>` in a page would run on the domain of your app, in the name of whoever is logged in. Name the elements you want to keep in `config/nera.php`:

```php
'html' => ['a', 'br', 'picture', 'source'],
```

An allowed element keeps a fixed set of safe attributes; `on…` attributes, `style`, `id` and `javascript:` addresses never stay. `script`, `style`, `iframe`, `object`, `embed`, `svg` and `form` cannot be allowed. `nera:status` names every entry of the list that is ignored.

## Checking a deploy: `nera:guard`

The token of Nera Pro can write to the whole repository; no Git host limits a token to a folder. `nera:guard` stops a deploy when a commit of Nera Pro changed anything but Markdown in the content folder and allowed file types in the asset folder.

```bash
php artisan nera:guard <from> [<to>]
```

It checks every commit after `<from>` up to `<to>` (by default `HEAD`) and ends with 0 when all is well, with 1 when a commit broke the rule, and with 2 when it could not check. **Stop the deploy at 1 and at 2.**

**On a server that pulls**, check before the new code is there. `HEAD` is what is live:

```bash
git fetch origin main
php artisan nera:guard HEAD FETCH_HEAD || exit 1
git merge --ff-only FETCH_HEAD
```

**In a pipeline**, compare with a fixed commit, the one that added this package. Do not compare with the previous push: a refused commit would then pass with the next one. The job needs the whole history.

```yaml
# .gitlab-ci.yml
guard:
    variables:
        GIT_DEPTH: 0
    script:
        - composer install --no-interaction
        - php artisan nera:guard <the commit that added the package>
```

With GitHub Actions, set `fetch-depth: 0` for `actions/checkout`.

After a refused commit, look at what happened and revert it. Then move the fixed commit on to the revert, or the check keeps finding the old one.

**How a commit of Nera Pro is recognized:** by the line `Edited in the Nera Pro editor.` in its message, or by the address of its author or committer in `guard.authors`:

```php
'guard' => [
    'authors' => ['nera-pro@example.com'],
],
```

Name only an address that belongs to Nera Pro alone. If Nera Pro uses the token of a person who also commits code, leave the list empty, or that code is refused too.

**What it does not do:** both marks can be forged. The check stops a mistake in Nera Pro, not somebody who stole its token. Against that, protect the main branch at your Git host and let Nera Pro write to another branch with a merge request. An account at the host that Nera Pro uses alone, with access to this one project, limits the damage further.

## Telling Nera Pro what is live: `nera:report`

At the end of a deploy, the package can tell Nera Pro which commit is live, so an editor sees when a change has arrived. Set the address and the secret Nera Pro gives you:

```dotenv
NERA_REPORT_URL=
NERA_REPORT_SECRET=
```

```bash
php artisan nera:report || true
```

Without an address the command does nothing and says so. It takes the commit from Git; a deploy without a Git repository on the server names it: `php artisan nera:report <commit>`. With `|| true`, a report that fails does not stop the deploy.

## Commands

| Command | What it does |
|---|---|
| `nera:install` | Creates the folders, the configuration and the link. `--force` overwrites `config/nera.php`. |
| `nera:status` | Shows the folders, the pages per language, the commit and what is wrong. Ends with 1 when the configuration is not valid. `--json` for scripts. |
| `nera:guard <from> [<to>]` | Checks the commits of Nera Pro before a deploy. |
| `nera:report [<commit>]` | Tells Nera Pro which commit is live. |

## Configuration

`config/app.yaml` names the default language and the two folders. It is YAML because Nera Pro reads it too, and Nera Pro never runs code of your repository.

`config/nera.php` holds the rest:

| Key | Default | Meaning |
|---|---|---|
| `source` | `release` | Read the files of the deploy. `branch`, reading a content branch live, is not available yet; `host`, `repository`, `branch`, `token`, `webhook_secret` and `disk` belong to it. |
| `cache` | `null` | The cache store for rendered text, `null` for the default store. `false` turns the cache off. |
| `html` | `[]` | [Raw HTML](#raw-html) elements to keep |
| `guard.authors` | `[]` | Addresses Nera Pro commits with |
| `report.url`, `report.secret` | `null` | Where to report what is live |

## Limits

-   **No data and no components in the text.** Markdown is rendered without placeholders. What comes from your app belongs in the layout around the page.
-   **A rollback of the app brings back the old texts,** because the content travels with the deploy.
-   **Internal links** are paths, as the editor writes them. When an address of your app changes, change the texts too.
-   **Images have one size.** Every image stays in the Git history.
-   **The app must lie at the root of its repository.**
-   **Texts whose exact wording somebody agreed to,** such as versioned terms, are better kept in the code of your app.

## License

MIT
