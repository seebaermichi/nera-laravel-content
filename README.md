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
-   [Static pages: no PHP for a page](#static-pages-no-php-for-a-page)
-   [Images and documents](#images-and-documents)
-   [Raw HTML](#raw-html)
-   [The live way: content without a deploy](#the-live-way-content-without-a-deploy)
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

Commit all of it, **the link included**: its target is relative, so every deploy has it without another step. A folder that is still empty gets a `.gitkeep`, because Git takes no empty folder along and the link would lead nowhere on the server. A second run changes nothing. `--no-interaction` takes the defaults.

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

## Static pages: no PHP for a page

A page of text is the same for every visitor, so the web server can deliver it as a file. Mark the routes whose pages it may take over:

```php
// routes/web.php
Route::neraPages('/info', layout: 'layouts.content')->neraStatic();
Route::view('/imprint', 'imprint')->neraStatic();

// A parameter needs its values:
Route::neraPages('/{locale}/info', layout: 'layouts.content')
    ->middleware(SetLocale::class)
    ->neraStatic(['locale' => ['en', 'de']]);
```

```bash
php artisan nera:export
```

The command asks your app for every address of the marked routes, as a guest, and writes the answers to `public/nera-static/`: `/info/help` becomes `public/nera-static/info/help/index.html`. Tell the web server to look there before it starts PHP. nginx, in place of the usual line in `location /`:

```nginx
location / {
    try_files $uri /nera-static$uri/index.html $uri/ /index.php?$query_string;
}
```

Apache, in `public/.htaccess` above the rule that sends requests to `index.php`:

```apache
RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$
RewriteCond %{DOCUMENT_ROOT}/nera-static%{REQUEST_URI}/index.html -f
RewriteRule ^ nera-static%{REQUEST_URI}/index.html [L]
```

Where there is no file, Laravel answers as before, so nothing breaks when the export is missing.

**Run `nera:export` in every deploy,** after `migrate` and after `artisan up`. The command removes the old files first and writes the new ones then, so a file is never older than the content once the command ran. Until then a deploy that keeps the folder (a `git pull` in place) still delivers the pages of the deploy before. In [the live way](#the-live-way-content-without-a-deploy) the package exports again after every switch, before `ContentUpdated` is fired. `php artisan nera:export --clear` removes the files. The folder ignores itself in Git.

**What an exported page cannot have:** it is the same for everybody, and no middleware runs for it.

-   Nothing of a visitor in the layout: no name of who is signed in, no flash message, no `@csrf`. The command refuses a page that holds the CSRF token; a signed-in state it cannot see, because it asks as a guest.
-   The language belongs in the address (`/de/info`), not in a session or a header.
-   The address answers every query string with the same file. Do not mark a page that reads the query.
-   Headers that Laravel sets are not there; the web server sets its own.
-   An address that answers with a redirect, an error or something that is no HTML is not written; the command names it and ends with 1.
-   On several servers each one runs the export itself.

## Images and documents

Put images and PDF files into the asset folder and write their path from there, with a leading slash:

```markdown
![Our garden](/img/garden.jpg)
```

If `assets/img/garden.jpg` exists, the page shows it from `/nera-assets/img/garden.jpg`, with its `width` and `height` and `loading="lazy"`. Any other address stays as it is, so `/images/hero.png` still means the `public/` folder of your app.

Add `max-width: 100%; height: auto` for images to your CSS, so a large one shrinks with the page.

A link is never rewritten. To link to a document in the asset folder, write its full address: `[Terms](/nera-assets/terms.pdf)`.

Allowed file types are `jpg`, `jpeg`, `png`, `gif`, `webp`, `avif` and `pdf`. SVG is not: it can hold a script that would run on the domain of your app. The package leaves an image of another type alone, but **the web server delivers whatever lies in the linked folder**. `nera:guard` checks what Nera Pro puts there; what you commit yourself is up to you.

### Tables under a strict content security policy

A column that is aligned in Markdown (`|---:|`) gets `style="text-align:right"`, as in Nera, and the class `nera-align-right` beside it. If the policy of your app blocks `style` attributes (`style-src` without `'unsafe-inline'`), add the three rules to your CSS:

```css
.nera-align-left { text-align: left; }
.nera-align-center { text-align: center; }
.nera-align-right { text-align: right; }
```

## Raw HTML

HTML in a Markdown file is removed by default. A `<script>` in a page would run on the domain of your app, in the name of whoever is logged in. Name the elements you want to keep in `config/nera.php`:

```php
'html' => ['a', 'br', 'picture', 'source'],
```

An allowed element keeps a fixed set of safe attributes; `on…` attributes, `style`, `id` and `javascript:` addresses never stay. `script`, `style`, `iframe`, `object`, `embed`, `svg` and `form` cannot be allowed. `nera:status` names every entry of the list that is ignored.

## The live way: content without a deploy

In the simple way a changed text is live after the next deploy. In the live way Nera Pro writes to a content branch, and the app fetches that branch itself: a change is live seconds after it was published, and no deploy runs.

```dotenv
NERA_SOURCE=branch
NERA_HOST=github                 # or gitlab, or https://gitlab.example.com
NERA_REPOSITORY=acme/app         # at GitLab the path with its namespace
NERA_BRANCH=content
NERA_TOKEN=                      # may read the repository, nothing else
NERA_WEBHOOK_SECRET=             # a long random text
NERA_DISK=local
```

**1. Create the branch** `content` at your Git host and choose it for the project in Nera Pro. Protect your main branch, so the token of Nera Pro reaches the content branch only.

**2. Give the app a token that reads.** GitHub: a fine-grained token for this one repository with "Contents: read-only". GitLab: a project access token with the scope `read_api` and the role Reporter. The package never writes.

**3. Add the webhook** at the host: the address `https://your-app.example/nera/webhook`, the content type `application/json`, the secret from `NERA_WEBHOOK_SECRET`, for push events. The route takes no session and no CSRF token and allows 60 requests a minute.

**4. Remove the link** `public/nera-assets` if the app had the simple way before, and commit that. In the live way the package delivers the asset folder itself; a link would hide what was fetched.

**5. Fetch for the first time,** and let the scheduler repeat it in case a webhook gets lost:

```bash
php artisan nera:sync
```

```php
// routes/console.php
Schedule::command('nera:sync')->everyTenMinutes();
```

**6. Run a queue worker.** The webhook answers at once and leaves the fetching to a job on the default queue. With the queue driver `sync` it runs in the request of the webhook.

What happens on a push to the content branch that touches the content folder or the asset folder:

1. The package fetches the Markdown files of the content folder and the allowed file types of the asset folder as they are in that commit, and checks each file against the hash Git names for it. Nothing else of the repository is fetched; links and files of other types are skipped.
2. It stores them on the disk under `nera/<commit>/`. Only when everything is there does it switch: from then on every request reads the new state, and the rendered pages of the old one are forgotten.
3. It writes the [static pages](#static-pages-no-php-for-a-page) anew, if a route is marked.
4. It fires `ContentUpdated`, and tells Nera Pro if `report.url` is set.

**Whatever fails, the pages that were live stay live,** and `ContentSyncFailed` says why. As long as nothing was ever fetched, the pages come from the release, so the content branch should start from your main branch. The three newest states stay on the disk, older ones are removed.

An app on several servers names a disk they share (`NERA_DISK=s3`). The package reads a small file from it for every page it shows.

### Events

```php
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Events\ContentUpdated;

Event::listen(function (ContentUpdated $event) {
    $event->commit;           // live now
    $event->previousCommit;   // null the first time
    $event->pages;            // [['name' => 'imprint', 'locale' => 'de', 'change' => 'modified'], …]
    $event->assets;           // [['path' => 'img/garden.jpg', 'change' => 'added'], …]
});

Event::listen(function (ContentSyncFailed $event) {
    $event->reason;           // see below
    $event->message;          // for your log, never for visitors
    $event->commit;           // what was to be fetched, when it is known
    $event->activeCommit;     // what stays live
});
```

`change` is `added`, `modified` or `removed`. The reasons:

| Reason | What happened |
|---|---|
| `configuration` | A key of `config/nera.php` is missing or wrong, or `config/app.yaml` is not valid. |
| `unauthorized` | The Git host refused the token. |
| `not_found` | The host does not know the repository, the branch or the commit. |
| `host` | The host could not be reached, answered with an error, or sent a file that is not the one the commit names. |
| `content` | More than 2,000 files, a file over 20 MiB, more than 250 MiB in all, or a path that leaves its folder. |
| `storage` | The disk did not take a file, or another sync was still running. |
| `unauthorized_delivery` | A delivery to the webhook did not carry the secret. Anybody who knows the address can cause this one, so do not page somebody for it. |

### Content changes on the content branch only

In the live way the release is no longer what visitors see, so a text that somebody changes directly on the main branch never shows, or is overwritten with the next merge. `nera:guard` stops a deploy that brings such a change: a file of the two folders that differs between `<from>` and `<to>` must be as the content branch has it now or had it before. It compares with `origin/<branch>`, so fetch that first:

```bash
git fetch origin content:refs/remotes/origin/content
git fetch origin main
php artisan nera:guard HEAD FETCH_HEAD || exit 1
git merge --ff-only FETCH_HEAD
```

`--remote=<name>` names another remote. Merging the content branch into the main branch from time to time keeps both together; with or without its history, both pass.

### In tests

In a test (`APP_ENV=testing`) the package reads from the repository and fetches nothing, whatever `source` says.

## Checking a deploy: `nera:guard`

The token of Nera Pro can write to the whole repository; no Git host limits a token to a folder. `nera:guard` stops a deploy when a commit of Nera Pro changed anything but Markdown in the content folder and allowed file types in the asset folder.

```bash
php artisan nera:guard <from> [<to>]
```

It checks every commit after `<from>` up to `<to>` (by default `HEAD`) and ends with 0 when all is well, with 1 when a commit broke the rule, and with 2 when it could not check. With `source: branch` it checks a [second rule](#content-changes-on-the-content-branch-only) too. **Stop the deploy at 1 and at 2.**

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

In the live way the package reports by itself after every switch, up to three times if Nera Pro does not answer; `nera:report` then names the fetched commit.

Without an address the command does nothing and says so. It takes the commit from Git; a deploy without a Git repository on the server names it: `php artisan nera:report <commit>`. With `|| true`, a report that fails does not stop the deploy.

## Commands

| Command | What it does |
|---|---|
| `nera:install` | Creates the folders, the configuration and the link. `--force` overwrites `config/nera.php`. |
| `nera:status` | Shows the folders, the pages per language, the commit and what is wrong; in the live way also when it was switched to and how far the content branch is ahead of the default branch. Ends with 1 when the configuration is not valid or the live way has nothing fetched yet. `--json` for scripts. |
| `nera:sync [--commit=<hash>]` | Fetches the content branch and switches to it (live way). Ends with 1 when it fails; what was live stays live. |
| `nera:guard <from> [<to>] [--remote=origin]` | Checks the commits of Nera Pro before a deploy, and in the live way that content changed on the content branch only. |
| `nera:report [<commit>]` | Tells Nera Pro which commit is live. |
| `nera:export [--clear]` | Writes the pages of the routes marked with `neraStatic()` to `public/nera-static/`, for the web server. Ends with 1 when an address could not be written. |

## Configuration

`config/app.yaml` names the default language and the two folders. It is YAML because Nera Pro reads it too, and Nera Pro never runs code of your repository.

`config/nera.php` holds the rest:

| Key | Default | Meaning |
|---|---|---|
| `source` | `release` | `release`: read the files of the deploy. `branch`: fetch the content branch, see [the live way](#the-live-way-content-without-a-deploy). |
| `host` | `null` | `github`, `gitlab` or the address of a GitLab of your own |
| `repository` | `null` | `owner/name`, at GitLab the path with its namespace |
| `branch` | `content` | The content branch |
| `token` | `null` | A token that may read the repository. Without `host`, `repository` and `token` the package reads from the release. |
| `webhook_secret` | `null` | The secret of the webhook. Without it every delivery is refused. |
| `disk` | `local` | The Laravel disk for what was fetched |
| `cache` | `null` | The cache store for rendered text, `null` for the default store. `false` turns the cache off. |
| `html` | `[]` | [Raw HTML](#raw-html) elements to keep |
| `guard.authors` | `[]` | Addresses Nera Pro commits with |
| `report.url`, `report.secret` | `null` | Where to report what is live |

## Limits

-   **No data and no components in the text.** Markdown is rendered without placeholders. What comes from your app belongs in the layout around the page.
-   **A rollback of the app brings back the old texts,** because the content travels with the deploy. Not in the live way: there the texts stay what the content branch says.
-   **The live way reads GitHub and GitLab,** gitlab.com or a GitLab of your own. Two pushes shortly after each other are fetched in the order their jobs run; the scheduled `nera:sync` puts the head of the branch in place again.
-   **Internal links** are paths, as the editor writes them. When an address of your app changes, change the texts too.
-   **Images have one size.** Every image stays in the Git history.
-   **The app must lie at the root of its repository.**
-   **Texts whose exact wording somebody agreed to,** such as versioned terms, are better kept in the code of your app.

## License

MIT
