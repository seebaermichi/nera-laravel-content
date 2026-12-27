# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-28

### Added

-   Markdown pages from the repository in the layouts of a Laravel app: `<x-nera::content>`, `Nera::page()`, `Nera::has()` and `Route::neraPages()`, one folder per language.
-   Images from the asset folder with their address under `/nera-assets`, `width`, `height` and `loading="lazy"`.
-   Raw HTML in a page is removed, or cleaned with the list `html` in `config/nera.php`.
-   `nera:install`, `nera:status`, `nera:guard` and `nera:report`.
