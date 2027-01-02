# Nera content for Laravel

[![Test](https://github.com/seebaermichi/nera-laravel-content/actions/workflows/tests.yml/badge.svg)](https://github.com/seebaermichi/nera-laravel-content/actions/workflows/tests.yml)
[![Packagist version](https://img.shields.io/packagist/v/nera-static/laravel-content)](https://packagist.org/packages/nera-static/laravel-content)

Render the Markdown pages of your Laravel app from the repository and edit them in Nera Pro.

The imprint, the privacy policy or an "About us" page is content, not code. With this package it lives as Markdown in the repository of your app and is shown in your own Blade layout. [Nera Pro](https://nera-pro.app) can connect to the repository and edit the files; saving is a commit. The package works without Nera Pro too.

Nera is known for fast static websites, and the pages of your app can be just that: mark their routes, and the web server delivers them [as HTML files](#static-pages-no-php-for-a-page), without starting PHP. This holds for the exported pages only; every other page comes from Laravel as before.

**What it is**

-   a renderer for the Markdown files in one folder of your repository, with one folder per language,
-   a Blade component, a facade and a route that show them in the layouts of your app,
-   the check, the webhook and the report that connect a deploy with Nera Pro.

**What it is not**

-   no CMS inside your app: there is no admin screen, no database table and no login; the editor is Nera Pro, or any text editor,
-   no page builder: a page is text, and the layout around it stays in your code,
-   no Nera site: the Nera generator is not involved, and nothing is built.

**Contents**

-   [Requirements](#requirements)
-   [Installation](#installation)
-   [Three ways to go live](#three-ways-to-go-live): [simple](#the-simple-way), [approval](#the-approval-way), [live](#the-live-way)
-   Writing: [Pages](#pages), [Languages](#languages), [One route for all pages](#one-route-for-all-pages), [Stacks](#stacks-texts-inside-your-own-views), [Images and documents](#images-and-documents), [Raw HTML](#raw-html)
-   [Static pages: no PHP for a page](#static-pages-no-php-for-a-page)
-   [Events](#events)
-   [Telling Nera Pro what is live](#telling-nera-pro-what-is-live)
-   [Security](#security)
-   [Commands](#commands)
-   [Configuration](#configuration)
-   [Limits](#limits)
-   [Leaving Nera Pro](#leaving-nera-pro)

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

`lang` is the language of the pages that lie directly in the content folder. Both folders are paths from the root of the repository (`docs/site/pages` is fine), and neither may lie in the other.

## Three ways to go live

| Way | Nera Pro writes to | The app reads | A change is live |
|---|---|---|---|
| [Simple](#the-simple-way) | the main branch | the files of the deploy | after the deploy |
| [Approval](#the-approval-way) | a content branch, with a merge request | the files of the deploy | after somebody merged it, and the deploy |
| [Live](#the-live-way) | a content branch | the content branch, fetched by the app | seconds later, without a deploy |

Start with the simple way. The other two build on it, and you can change later: the branch is a choice on the project page in Nera Pro, the source a line in `.env`.

On GitLab a merge request, on GitHub a pull request: this text says merge request for both.

### The simple way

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

**3. Show it.** `x-app-layout` stands for the layout component of your app, here one that takes a title:

```blade
{{-- resources/views/imprint.blade.php --}}
<x-app-layout :title="Nera::page('imprint')->meta('title')">
    <x-nera::content page="imprint" />
</x-app-layout>
```

```php
// routes/web.php
Route::view('/imprint', 'imprint');
```

Or let [one route](#one-route-for-all-pages) show every page.

**4. Look at the result** and at what the package knows:

```bash
php artisan nera:status
```

**5. Commit, push, deploy.** Commit `pages/`, `assets/`, `config/app.yaml`, `config/nera.php` and the link `public/nera-assets`.

**6. Add [`nera:guard`](#check-the-deploy-neraguard) to the deploy.** Only now: the check runs in the code that is live, and before this first deploy that code does not know the command.

**7. Connect the repository in Nera Pro.**

-   *GitHub:* install the Nera Pro GitHub App and choose **Only select repositories**, with this one repository.
-   *GitLab:* Nera Pro needs an access token with the role Maintainer and the scope `api`; it adds its webhook with it. Use a token that reaches this one project only, see [an access of its own](#an-access-of-its-own-for-nera-pro).

The `content` block in `config/app.yaml` tells Nera Pro that this is a content project. From now on a text is changed there, and it is live after the next deploy. If your host does not deploy by itself on a push to the main branch, set that up.

**8. Optional: [report what is live](#telling-nera-pro-what-is-live),** so an editor sees when a change has arrived.

### The approval way

Nobody but you brings a text to the main branch: Nera Pro writes to a content branch and opens a merge request. The app needs no other setting than in the simple way.

**1. Do steps 1 to 5 of [the simple way](#the-simple-way)**, and connect the repository.

**2. Create the content branch** from your main branch. Nera Pro creates none:

```bash
git push origin main:refs/heads/content
```

**3. Protect the main branch** at the host, so that a push to it is refused, from Nera Pro too:

-   *GitLab:* Settings → Repository → Protected branches (in newer versions: Branch rules). For `main` set **Allowed to push and merge** to **No one** and **Allowed to merge** to **Maintainers**. The default is not enough: it lets every Maintainer push, and the token of Nera Pro is one.
-   *GitHub:* Settings → Rules → Rulesets. Add a branch ruleset for the default branch with **Require a pull request before merging**, and leave Nera Pro out of the bypass list.

Your own changes go through a merge request then, too.

**4. Choose the branch in Nera Pro.** On the project page under **Branch**, enter `content`, tick **Open a merge request into the default branch after a change** and save.

**5. Merge.** After a change Nera Pro opens a merge request if none is open. There is never more than one: later changes are added to it. Nera Pro never merges; you do, or the auto-merge of your host. The change is live after the deploy that follows.

Two things keep the branches together:

-   Do not let the host delete the content branch after the merge.
-   When you change content on the main branch yourself, merge the main branch into the content branch. Nera Pro shows and edits what is on the content branch.

### The live way

The app fetches the content branch itself: a change is live seconds after it was published, and no deploy runs.

**1. Do steps 1 to 5 of [the simple way](#the-simple-way)**, and steps 2 to 4 of [the approval way](#the-approval-way). The merge request is optional here: visitors see a change before it is merged. Merging from time to time keeps the main branch up to date, for the case that nothing was fetched yet and for everybody who works on the code.

**2. Give the app a token that reads,** nothing more. The package never writes.

-   *GitHub:* a fine-grained personal access token, **Only select repositories** with this one, and the repository permission **Contents: Read-only**.
-   *GitLab:* a project access token with the role **Reporter** and the scope `read_api`.

It is not the token of Nera Pro. When it expires, the pages stay as they are and `ContentSyncFailed` says `unauthorized`.

**3. Set the source** in the `.env` file of the server:

```dotenv
NERA_SOURCE=branch
# github, gitlab, or the address of your own GitLab: https://gitlab.example.com
NERA_HOST=github
# at GitLab the path with its namespace: group/sub/project
NERA_REPOSITORY=acme/app
NERA_BRANCH=content
NERA_TOKEN=
# the secret of the webhook, see step 5
NERA_WEBHOOK_SECRET=
NERA_DISK=local
```

Leave `NERA_SOURCE` out of your local `.env`: the package reads the files you are working on then.

**4. Remove the link** `public/nera-assets` and commit that:

```bash
git rm public/nera-assets
```

In the live way the package delivers the asset folder itself; a link would hide what was fetched. Deploy, so the app has the new setting.

**5. Add the webhook** at the host. The address is `https://your-app.example/nera/webhook`.

-   *GitHub:* Settings → Webhooks → Add webhook. **Content type** `application/json`, **Secret** the value of `NERA_WEBHOOK_SECRET`, **Just the push event**.
-   *GitLab:* Settings → Webhooks → Add new webhook. Choose **Generate signing token** and put the token GitLab shows, it begins with `whsec_`, into `NERA_WEBHOOK_SECRET`; GitLab shows it once. Trigger **Push events**, for the branch `content`.
-   *A GitLab before 19.0* has no signing token. Enter a long random text of your own as **Secret token** and as `NERA_WEBHOOK_SECRET`.

For GitHub and for a secret token, this prints a secret:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

The package checks what the secret is made for: GitHub's signature of the body, GitLab's signature of id, time stamp and body (not older than five minutes), or the plain secret token. With a signing token in `NERA_WEBHOOK_SECRET` it takes nothing but a signature.

The route takes no session and no CSRF token and allows 60 requests a minute.

**6. Fetch for the first time,** and let the scheduler repeat it in case a webhook gets lost:

```bash
php artisan nera:sync
php artisan nera:status
```

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('nera:sync')->everyTenMinutes();
```

**7. Run a queue worker.** The webhook answers at once and leaves the fetching to a job on the default queue. With the queue driver `sync` it runs in the request of the webhook.

What happens on a push to the content branch that touches the content folder or the asset folder. The delivery only starts it: the package asks the host for the head of the branch, so deliveries that arrive late, twice or in another order end at the newest state.

1. The package fetches the Markdown files of the content folder and the allowed file types of the asset folder as they are at the head of the content branch, and checks each file against the hash Git names for it. Nothing else of the repository is fetched; links and files of other types are skipped.
2. It stores them on the disk under `nera/<commit>/`. Only when everything is there does it switch: from then on every request reads the new state, and the rendered pages of the old one are forgotten.
3. It writes the [static pages](#static-pages-no-php-for-a-page) anew, if a route is marked.
4. It fires [`ContentUpdated`](#events), and tells Nera Pro if `report.url` is set.

**Whatever fails, the pages that were live stay live,** and `ContentSyncFailed` says why. As long as nothing was ever fetched, the pages come from the release. The three newest states stay on the disk, older ones are removed.

An app on several servers names a disk they share (`NERA_DISK=s3`). The package reads a small file from it for every page it shows. With a folder per release, the disk must outlive a release, as Laravel's shared `storage/` does.

In a test (`APP_ENV=testing`) the package reads from the repository and fetches nothing, whatever `source` says.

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

`SetLocale` is a middleware of your app, for example:

```php
// app/Http/Middleware/SetLocale.php
public function handle(Request $request, Closure $next): Response
{
    app()->setLocale($request->route('locale'));

    return $next($request);
}
```

With the prefix `/`, the route matches every address. Register it last then.

## Stacks: texts inside your own views

Some texts are no page: the opening hours in the footer, the three features on the start page. Write each as a file with **`type: stack`** and place it in a Blade view. The editor changes the text; the markup around it stays in your code.

```markdown
---
type: stack
slug: opening_hours
title: Opening hours
---
Monday to Friday, 9 am to 5 pm
```

```blade
<x-nera::stack name="opening_hours" />
<x-nera::stack name="opening_hours" locale="de" />
```

The file may lie anywhere in the content folder. Its **key** is the `slug`, exactly as written. Without a `slug` it is the `title` in lower case, with underscores for spaces: `Opening hours` is `opening_hours`. Set a `slug`, or the key changes when somebody edits the title.

**Several in a row** share a `stack_group`, and `stack_order` puts them in order:

```markdown
---
type: stack
stack_group: home_features
stack_order: 1
title: Fast
---
Your pages are files.
```

```blade
@foreach (Nera::stacks('home_features') as $feature)
    <section>
        <h2>{{ $feature->meta('title') }}</h2>
        {!! $feature->html() !!}
    </section>
@endforeach
```

Stacks without a `stack_order` come last, by their path. A stack in a group needs no `slug`; without one it is reached through the group only.

In PHP:

```php
$hours = Nera::stack('opening_hours');       // or null
$hours?->html();

Nera::stacks('home_features', 'de');         // a list, empty when there is none
```

Both give the same object as `Nera::page()`; its `name` is the file, such as `stacks/hours`.

-   **Languages work as for pages:** the file for German lies in `de/` and says `lang: de`. Use the same `slug` or `stack_group` in every language. There is no fallback.
-   **A missing stack leaves its place empty** and writes a warning to the log. The rest of the page is shown. `Nera::stack()` returns `null` and logs nothing.
-   **A stack is never a page.** It has no address: `Nera::page()`, `<x-nera::content>` and `Route::neraPages()` answer with a 404, and it is not exported. A [static page](#static-pages-no-php-for-a-page) that shows it holds its text.
-   **Two stacks with the same key** in one language: the one with the later path wins, and `nera:status` names both.
-   `stack_layout`, which `@nera-static/plugin-stacks` knows, is ignored: a content file never chooses a template of your app.

In Nera Pro, a new page in a folder that holds only stacks becomes a stack too. Create the first one of a folder in the repository, and give stacks folders of their own.

## Images and documents

Put images and PDF files into the asset folder and write their path from there, with a leading slash:

```markdown
![Our garden](/img/garden.jpg)
```

If `assets/img/garden.jpg` exists, the page shows it from `/nera-assets/img/garden.jpg`, with its `width` and `height` and `loading="lazy"`. The full address, `/nera-assets/img/garden.jpg`, gives the same. Any other address stays as it is, so `/images/hero.png` still means the `public/` folder of your app.

Add `max-width: 100%; height: auto` for images to your CSS, so a large one shrinks with the page.

A link is never rewritten. To link to a document or a photo in the asset folder, write its full address: `[Terms](/nera-assets/terms.pdf)`.

Allowed file types are `jpg`, `jpeg`, `png`, `gif`, `webp`, `avif` and `pdf`. SVG is not: it can hold a script that would run on the domain of your app. The ending alone does not make a file an allowed one:

-   The file starts the way its type does, a JPEG as a JPEG and a PDF as a PDF. A script renamed to `photo.jpg` is no image.
-   No other part of the name is an ending a web server runs: `team.php.jpg` is refused, `team.2026.jpg` is fine. An Apache with `AddHandler` runs a file with `.php` anywhere in its name.

Nera Pro commits no other file, and re-encodes every image before it commits it. The package leaves a file alone that breaks one of these rules, but **the web server delivers whatever lies in the linked folder**. [`nera:guard`](#check-the-deploy-neraguard) checks what Nera Pro puts there; what you commit yourself is up to you. In [the live way](#the-live-way) the package delivers the folder itself, and only these types.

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

## Static pages: no PHP for a page

A page of text is the same for every visitor, so the web server can deliver it as a file. This is optional and works in all three ways. Mark the routes whose pages it may take over:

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

**Run `nera:export` in every deploy.** It removes the old files first and then writes the new ones, so a file is never older than the content once the command ran. Where it goes depends on the deploy:

-   *A folder per release* (Laravel Forge with zero downtime): after the assets are built and before `$ACTIVATE_RELEASE()`. The new release then goes live with its pages.

    ```bash
    npm run build
    $FORGE_PHP artisan nera:export

    $ACTIVATE_RELEASE()
    ```

-   *In place* (a `git pull` on the server): after `migrate`, after the build and after `artisan up`. Until then the web server still delivers the pages of the deploy before.

The command ends with 1 when it could not write an address. Add `|| true` if your script stops at an error and the deploy should go on: Laravel answers that page then.

**In the live way** the package exports again after every switch, before `ContentUpdated` is fired. Run the command in the deploy too, because the layout comes from there.

**Maintenance mode** does not reach an exported page: the web server delivers it without asking Laravel. If the whole site is to be down, remove the files first. While the app is down, `nera:export` writes nothing.

```bash
php artisan nera:export --clear
php artisan down
# …
php artisan up
php artisan nera:export
```

The folder ignores itself in Git.

**What an exported page cannot have:** it is the same for everybody, and no middleware runs for it.

-   Nothing of a visitor in the layout: no name of who is signed in, no flash message, no `@csrf`. The command refuses a page that holds the CSRF token; a signed-in state it cannot see, because it asks as a guest.
-   The language belongs in the address (`/de/info`), not in a session or a header.
-   The address answers every query string with the same file. Do not mark a page that reads the query.
-   Headers that Laravel sets are not there; the web server sets its own.
-   An address that answers with a redirect, an error or something that is no HTML is not written; the command names it and ends with 1.
-   On several servers each one runs the export itself. In the live way only the server that switches writes anew; run `nera:export` on the others, or do not mark routes there.

## Events

In the live way the package fires an event after every switch and after every failure. In the other two ways content changes with a deploy, and there are no events.

```php
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Events\ContentUpdated;

Event::listen(function (ContentUpdated $event) {
    $event->commit;           // live now
    $event->previousCommit;   // null the first time
    $event->pages;            // [['name' => 'imprint', 'locale' => 'de', 'change' => 'modified'], …]
    $event->assets;           // [['path' => 'img/garden.jpg', 'change' => 'added'], …]
    $event->stacks;           // [['name' => 'stacks/hours', 'locale' => 'de', 'key' => 'opening_hours', 'group' => null, 'change' => 'modified'], …]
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

**Clearing a CDN.** `ContentUpdated` names what changed, so a listener can clear just that. A [stack](#stacks-texts-inside-your-own-views) is different: the package does not know which pages show it, so clear everything when `$event->stacks` is not empty. The addresses are those of your app:

```php
// app/Providers/AppServiceProvider.php, in boot()
Event::listen(function (ContentUpdated $event) {
    if ($event->stacks !== []) {
        Http::withToken(config('services.cdn.token'))
            ->post(config('services.cdn.purge_url'), ['purge_everything' => true]);

        return;
    }

    $addresses = collect($event->pages)
        ->where('locale', 'en')
        ->map(fn (array $page) => url($page['name'] === 'index' ? '/info' : '/info/'.$page['name']))
        ->merge(collect($event->assets)->map(fn (array $asset) => url('/nera-assets/'.$asset['path'])));

    if ($addresses->isNotEmpty()) {
        Http::withToken(config('services.cdn.token'))
            ->post(config('services.cdn.purge_url'), ['files' => $addresses->values()->all()]);
    }
});
```

When the event fires, the new pages are live and [exported](#static-pages-no-php-for-a-page), so the CDN fetches the new state.

## Telling Nera Pro what is live

With a report, Nera Pro says for a change whether it is **Live** or **Not live yet**, on the project page and in the editor. Without one it cannot know, and shows nothing.

**1.** On the project page in Nera Pro, under **What is live**, choose **Set up the report** and copy the two lines into the `.env` file of the server:

```dotenv
NERA_REPORT_URL=
NERA_REPORT_SECRET=
```

**2.** Report at the end of each deploy. On Laravel Forge this is the last line of the deploy script; elsewhere it is `php` instead of `$FORGE_PHP`:

```bash
$FORGE_PHP artisan nera:report || true
```

With `|| true`, a report that fails does not stop the deploy. In [the live way](#the-live-way) you need no line: the package reports by itself after every switch, up to three times if Nera Pro does not answer.

The command takes the commit from Git; a deploy without a Git repository on the server names it: `php artisan nera:report <commit>`. Without an address it does nothing and says so.

The report holds the commit, the source, the name of the content branch, the Git hash of the content folder and the version of the package. It is signed with the secret and holds nothing about your visitors.

## Security

The access of Nera Pro reaches your whole repository; no Git host limits a token to a folder. Three layers keep it to the content:

1.  **Nera Pro refuses.** For a content project it commits Markdown in the content folder and the [allowed file types](#images-and-documents) in the asset folder, nothing else. It cannot change `config/app.yaml`.
2.  **The package ignores the rest.** It renders `.md` files of the content folder only, never runs Blade or PHP in them, and removes [raw HTML](#raw-html). In the live way it fetches and delivers the allowed types only.
3.  **A check outside of Nera Pro:** a [protected main branch](#the-approval-way) in the approval and the live way, [`nera:guard`](#check-the-deploy-neraguard) in the simple way. Without it the simple way is as safe as the first layer.

**What the third layer does not do.** It stops a mistake in Nera Pro. It is no wall against somebody who stole its access: the marks `nera:guard` looks for can be forged, and an access with the rights Nera Pro needs (at GitLab the role Maintainer) may also change the protection of a branch. What limits that damage is [an access of its own](#an-access-of-its-own-for-nera-pro).

### Check the deploy: `nera:guard`

The command stops a deploy when a commit of Nera Pro changed anything but content.

```bash
php artisan nera:guard <from> [<to>]
```

It checks every commit after `<from>` up to `<to>` (by default `HEAD`) and ends with 0 when all is well, with 1 when a commit broke the rule, and with 2 when it could not check. **Stop the deploy at 1 and at 2.**

**Run it with the code that is live, never with the new one.** `php artisan` loads the code it lies in, and the new code is what has not been checked yet.

*On a server that pulls,* before the new code is there. `HEAD` is what is live:

```bash
git fetch origin main
php artisan nera:guard HEAD FETCH_HEAD || exit 1
git merge --ff-only FETCH_HEAD
```

*On Laravel Forge with zero downtime,* between `cd $FORGE_RELEASE_DIRECTORY` and `$FORGE_COMPOSER install`. The live release checks the commit of the new one. Keep it in one line, and replace `your-app.example`:

```bash
(cd /home/forge/your-app.example/current && git fetch -q "$(git -C "$FORGE_RELEASE_DIRECTORY" remote get-url origin)" main && $FORGE_PHP artisan nera:guard HEAD "$(git -C "$FORGE_RELEASE_DIRECTORY" rev-parse HEAD)") || exit 1
```

*In a pipeline,* check out a fixed commit you trust, the one that added this package, and compare the new one with it. Do not compare with the previous push: a refused commit would then pass with the next one. The job needs the whole history.

```yaml
# .gitlab-ci.yml
guard:
    variables:
        GIT_DEPTH: 0
    script:
        - git checkout --quiet <the commit that added the package>
        - composer install --no-interaction
        - php artisan nera:guard HEAD "$CI_COMMIT_SHA"
```

With GitHub Actions, set `fetch-depth: 0` for `actions/checkout` and use `"$GITHUB_SHA"`.

**After a refused commit,** look at what happened and revert it. The refused commit stays in the range, also after the revert: deploy once without the line, or move the fixed commit of the pipeline on to the revert.

**How a commit of Nera Pro is recognized:** by the line `Nera-Pro: content`, the last of the message of every commit Nera Pro makes to your repository, or by the address of its author or committer in `guard.authors`. The project page in Nera Pro names the address:

```php
'guard' => [
    'authors' => ['nera-pro@example.com'],
],
```

**After a squash merge** the commit on the main branch does not carry the line: the host writes a message of its own, with the user of Nera Pro's token as the author. Name that address in `guard.authors` if you squash, or the check passes the commit unread. The commits of the content branch are checked either way, where the pipeline runs for the branch.

Name only an address that belongs to Nera Pro alone. If Nera Pro uses the token of a person who also commits code, leave the list empty, or that code is refused too.

### Content changes on the content branch only

In the live way the release is no longer what visitors see, so a text that somebody changes directly on the main branch never shows, or is overwritten with the next merge. With `source: branch`, `nera:guard` checks a second rule: a file of the two folders that differs between `<from>` and `<to>` must be as the content branch has it now or had it before. It compares with `origin/<branch>`, so fetch that first:

```bash
git fetch origin content:refs/remotes/origin/content
git fetch origin main
php artisan nera:guard HEAD FETCH_HEAD || exit 1
git merge --ff-only FETCH_HEAD
```

`--remote=<name>` names another remote. A merge of the content branch into the main branch passes, with or without its history.

### An access of its own for Nera Pro

Let Nera Pro reach this one repository and nothing else.

-   *GitHub:* choose **Only select repositories** when you install the GitHub App. The App commits under its own name.
-   *GitLab with project access tokens:* create one in this project, with the role Maintainer and the scope `api`. It reaches this project only. On gitlab.com they belong to the paid plans, as GitLab says.
-   *GitLab without them:* a personal token reaches every project of its user. Create an account at the host that only Nera Pro uses, make it Maintainer in this one project, and create the token there. Its address goes into `guard.authors`.

### What Nera Pro learns about your repository

-   **It is told about every push and every pipeline.** On GitLab Nera Pro adds a webhook to the project, on GitHub its App has one. Of a push it reads the repository, the branch and the changed paths, to see whether content changed. Of a pipeline it reads its status, its commit, its times and its link, and the names of its jobs when it failed. The Git host decides what a delivery holds, and sends more than that, such as commit messages.
-   **It fetches** `config/app.yaml`, the files of the content folder, the list of the asset folder and the files of it that somebody looks at, and the history of the pages. The code of your app is never fetched.
-   **The app tells it** which commit is live, if you [set up the report](#telling-nera-pro-what-is-live).

## Commands

| Command | What it does |
|---|---|
| `nera:install` | Creates the folders, the configuration and the link. `--force` overwrites `config/nera.php`. |
| `nera:status` | Shows the folders, the pages and the stacks per language, the commit and what is wrong; in [the live way](#the-live-way) also when it was switched to and how far the content branch is ahead of the default branch. Ends with 1 when the configuration is not valid or the live way has nothing fetched yet. `--json` for scripts. |
| `nera:sync [--commit=<hash>]` | Fetches the content branch and switches to it (live way). Ends with 1 when it fails; what was live stays live. |
| `nera:guard <from> [<to>] [--remote=origin]` | Checks the commits of Nera Pro before a deploy, and in the live way that content changed on the content branch only. |
| `nera:report [<commit>]` | Tells Nera Pro which commit is live. |
| `nera:export [--clear]` | Writes the pages of the routes marked with `neraStatic()` to `public/nera-static/`, for the web server. Ends with 1 when an address could not be written. |

## Configuration

`config/app.yaml` names the default language and the two folders. It is YAML because Nera Pro reads it too, and Nera Pro never runs code of your repository. Nera Pro reads it from the default branch and never writes it. The `content` block is what makes the repository a content project for Nera Pro.

`config/nera.php` holds the rest. All but `html` and `guard.authors` can be set in `.env` (`NERA_SOURCE`, `NERA_HOST`, …). After a change on a server with cached configuration, run `php artisan config:cache` and `php artisan route:cache` again: the live way registers routes of its own.

| Key | Default | Meaning |
|---|---|---|
| `source` | `release` | `release`: read the files of the deploy. `branch`: fetch the content branch, see [the live way](#the-live-way). |
| `host` | `null` | `github`, `gitlab` or the address of a GitLab of your own |
| `repository` | `null` | `owner/name`, at GitLab the path with its namespace |
| `branch` | `content` | The content branch |
| `token` | `null` | A token that may read the repository. Without `host`, `repository` and `token` the package reads from the release. |
| `webhook_secret` | `null` | The secret of the webhook. Without it every delivery is refused. |
| `disk` | `local` | The Laravel disk for what was fetched |
| `cache` | `null` | The cache store for rendered text, `null` for the default store. `false` turns the cache off. |
| `html` | `[]` | [Raw HTML](#raw-html) elements to keep |
| `guard.authors` | `[]` | Addresses Nera Pro commits with |
| `report.url`, `report.secret` | `null` | Where to [report what is live](#telling-nera-pro-what-is-live) |

## Limits

**Text**

-   **No data and no components in the text.** Markdown is rendered without placeholders, and a [stack](#stacks-texts-inside-your-own-views) is placed in a view, not in the text of a page. What comes from your app, such as the address of the operator, belongs in the layout around the page.
-   **Internal links** are paths, as the editor writes them. When an address of your app changes, change the texts too.
-   **Some texts are better kept in the code of your app:** versioned terms whose exact wording somebody agreed to, the markup of a start page, everything that reads data of the app, and the texts in `lang/*.json`.

**Deploy**

-   **A rollback of the app brings back the old texts.** In the simple and the approval way the content travels with the deploy, so an older release has the older texts, also those changed in Nera Pro since. The files in the repository are not touched: the next deploy brings the new texts back. In the live way a rollback leaves the texts alone.
-   **The live way reads GitHub and GitLab,** gitlab.com or a GitLab of your own. Two pushes shortly after each other are fetched in the order their jobs run; the scheduled `nera:sync` puts the head of the branch in place again.

**Images**

-   **Images have one size;** there are no smaller variants for small screens.
-   **Every uploaded image stays in the Git history.** Nera Pro reduces an upload to 2560 pixels on its longer side and counts it towards the storage of your plan.

**Static pages**

-   **An exported page is the same for every visitor,** and no middleware runs for it: no signed-in state, no CSRF token, no flash message, no redirect by language and no headers from Laravel. The language must be in the address. The web server needs [a line of its own](#static-pages-no-php-for-a-page).
-   **In the live way only the server that switches exports anew;** every other one needs its own run. Images still come through the route of the package there, so through PHP.

**Repository**

-   **The app must lie at the root of its repository.**
-   **Nera Pro does not sign its commits** for you, so do not require signed commits on the branch it writes to.
-   **The commit messages of Nera Pro have a fixed form** (`Update …`, `Delete …`); there is no prefix to set.

## Leaving Nera Pro

The content is yours all along: Markdown files in your repository. To take a project out of Nera Pro:

**1. Publish or drop what is saved.** Changes somebody saved in Nera Pro without publishing them are not in the repository yet.

**2. Remove it from Nera Pro.** An owner of the team opens the project page and chooses **Remove from Nera Pro** at its end. Nera Pro removes the webhook it added to the GitLab project and deletes what it stored about the project, with the access token if no other project uses it. If GitLab does not let it remove the webhook, for example because the token has expired, Nera Pro says so; delete it in GitLab under Settings → Webhooks.

**3. Take the access back at the host.** GitLab: revoke the access token. GitHub: take the repository out of the Nera Pro GitHub App.

**4. Clean up in the app.** Remove the two `NERA_REPORT_…` lines from `.env` and `nera:report` and `nera:guard` from the deploy.

The files stay in the repository, and the package goes on rendering them, in the live way too: the app fetches the content branch from the Git host, not from Nera Pro. Edit the files with whatever you like.

## License

MIT
