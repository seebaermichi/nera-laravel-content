# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.1] - 2027-01-02

### Fixed

-   An image written with its full address, `![Our garden](/nera-assets/img/garden.jpg)`, gets its `width` and `height` and `loading="lazy"` too. Before, only the short address `/img/garden.jpg` did.

## [1.5.0] - 2026-12-29

### Added

-   Stacks: a Markdown file with `type: stack` is a text you place in a view of your own, with `<x-nera::stack name="opening_hours" />` or `Nera::stack('opening_hours')`. `Nera::stacks('home_features')` gives a group (`stack_group`) in the order of `stack_order`. Keys and order follow `@nera-static/plugin-stacks`, per language. A stack that is missing leaves its place empty and is named in the log.
-   `ContentUpdated` has the new property `stacks` with the stacks that changed.
-   `nera:status` counts stacks per language and names a key that is there twice, a stack nothing can show, and a `stack_group` or `stack_order` that does not count; `--json` has the new key `stacks`. It ends with 1 when the disk of the live way does not give every file of the active state.

### Changed

-   A file with `type: stack` is no page any more: `Nera::page()`, `<x-nera::content>` and `Route::neraPages()` answer with a 404, `Nera::has()` with `false`, and it is neither exported nor counted as a page nor named in `ContentUpdated->pages`. If you show such a file with `<x-nera::content page="…" />` today, use `<x-nera::stack name="…" />`, or remove the `type`.
-   The package reads the content folder once and remembers which page and stack is where until a Markdown file changes. `nera:export` uses that too.

## [1.4.0] - 2026-12-29

### Added

-   The webhook takes the signing token GitLab recommends since 19.0. Put the token GitLab generates (`whsec_…`) into `NERA_WEBHOOK_SECRET`: the package then checks the signature over id, time stamp and body of every delivery, takes none older than five minutes, and no longer takes a plain token. A secret token of your own works as before.

### Changed

-   A delivery to the webhook only starts the sync, which fetches the head of the content branch. Before, the sync fetched the commit the delivery named, so a delivery that arrived late or a second time put an older state live until the next `nera:sync`.
-   The README says what a squash merge means for `nera:guard` (name the address of Nera Pro's token in `guard.authors`) and names GitLab's branch rules.

## [1.3.0] - 2026-12-28

### Changed

-   `nera:guard` tells a commit of Nera Pro by the line `Nera-Pro: content`, which Nera Pro 1.60.0 writes as the last line of every commit to a content project. The line it read before, `Edited in the Nera Pro editor.`, was only in the commit of an edited page, so a new page, a restore and every commit of the media library went unchecked unless `guard.authors` named the address. Commits made before Nera Pro 1.60.0 are told by `guard.authors` alone.
-   A file of the asset folder is no longer judged by its last ending alone. It must start the way its type does (a JPEG as a JPEG, a PDF as a PDF), and no other part of its name may be an ending a web server runs (`team.php.jpg`). `nera:guard` refuses a commit of Nera Pro that breaks this, the live way neither fetches nor delivers such a file, and an image like that gets no `/nera-assets` address.

### Fixed

-   `nera:export` left one session behind for every address it rendered when the session driver stores sessions (`file`, `database`). It removes them now.

## [1.2.1] - 2026-12-28

### Changed

-   The README is a complete guide: the three ways (simple, approval, live) step by step with the settings at GitHub and GitLab, Laravel Forge, maintenance mode, clearing a CDN from `ContentUpdated`, a chapter on security with what Nera Pro learns about a repository, all limits, and how to leave Nera Pro.

### Fixed

-   The README's pipeline example ran `nera:guard` with the code it was to check. It now runs it from the commit you trust.

## [1.2.0] - 2026-12-28

### Added

-   Static pages: a route marked with `neraStatic()`, `Route::neraPages()` or one of the app, is written as HTML files to `public/nera-static/` by `nera:export`, and the web server delivers them without starting PHP. The live way exports again after every switch. `nera:export --clear` removes the files.
-   `nera:status` shows the marked routes and the exported pages; `--json` has the new key `static`.

## [1.1.0] - 2026-12-28

### Added

-   The live way (`source: branch`): the app fetches the content branch from GitHub or GitLab and shows a change seconds after it was published, without a deploy. `POST /nera/webhook` takes the push of the host, `nera:sync` fetches on a schedule, and `GET /nera-assets/{path}` delivers the fetched images and documents. Whatever fails, the pages that were live stay live.
-   The events `ContentUpdated` and `ContentSyncFailed`.
-   A report to Nera Pro after every switch of the live way; `nera:report` names the fetched commit there.
-   `nera:guard` checks a second rule with `source: branch`: a content file that changed on the main branch is as the content branch has or had it. New option `--remote`.
-   `nera:status` shows the fetched commit, when it was switched to and how far the content branch is ahead; `--json` has the new keys `switched_at` and `ahead`.
-   An aligned table cell carries a class beside its `style` attribute (`nera-align-left`, `nera-align-center`, `nera-align-right`), for apps whose content security policy blocks `style` attributes.

### Fixed

-   `nera:install` puts a `.gitkeep` into a folder that is empty. Git takes no empty folder along, so the link `public/nera-assets` led nowhere after a deploy.

## [1.0.0] - 2026-12-28

### Added

-   Markdown pages from the repository in the layouts of a Laravel app: `<x-nera::content>`, `Nera::page()`, `Nera::has()` and `Route::neraPages()`, one folder per language.
-   Images from the asset folder with their address under `/nera-assets`, `width`, `height` and `loading="lazy"`.
-   Raw HTML in a page is removed, or cleaned with the list `html` in `config/nera.php`.
-   `nera:install`, `nera:status`, `nera:guard` and `nera:report`.
