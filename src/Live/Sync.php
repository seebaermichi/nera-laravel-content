<?php

namespace NeraStatic\LaravelContent\Live;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Foundation\Application;
use NeraStatic\LaravelContent\Assets;
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Events\ContentUpdated;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Export\Exporter;
use NeraStatic\LaravelContent\Images;
use NeraStatic\LaravelContent\Jobs\ReportCommit;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\PageList;
use NeraStatic\LaravelContent\Path;
use Throwable;

/**
 * The live way: fetch the content folder and the asset folder at a commit,
 * store them whole, and only then switch to them.
 *
 * @internal
 *
 * @phpstan-import-type Manifest from Store
 */
final class Sync
{
    /** More files than this in both folders together are not fetched. */
    public const FILES = 2000;

    /** A file larger than this is not fetched: 20 MiB. */
    public const FILE_BYTES = 20 * 1024 * 1024;

    /** More than this in both folders together is not fetched: 250 MiB. */
    public const BYTES = 250 * 1024 * 1024;

    /** The states that stay on the disk: the active one and the two before it. */
    public const KEEP = 3;

    private const LOCK = 'nera:sync';

    public function __construct(
        private readonly Application $app,
        private readonly Nera $nera,
        private readonly int $files = self::FILES,
        private readonly int $fileBytes = self::FILE_BYTES,
        private readonly int $bytes = self::BYTES,
    ) {}

    /**
     * Fetches a commit, by default the head of the content branch, and
     * switches to it. Whatever fails: the old state stays, and
     * `ContentSyncFailed` says why.
     */
    public function run(?string $commit = null): Outcome
    {
        if (! $this->nera->live()) {
            return new Outcome(Outcome::OFF);
        }

        $active = null;
        $before = null;
        $lock = null;

        try {
            $store = $this->nera->store();
            $active = $store->active()['commit'] ?? null;
            $config = $this->app->make('config');
            $host = Host::make($config->get('nera.host'), $config->get('nera.repository'), $config->get('nera.token'));
            $branch = $config->get('nera.branch');

            if (! is_string($branch) || $branch === '') {
                throw new SyncFailed('configuration', 'config/nera.php, key `branch`: is not set.');
            }

            // One sync at a time, on every server that shares the cache.
            $lock = $this->lock();
            $commit ??= $host->head($branch);

            if (! Store::commit($commit)) {
                throw new SyncFailed('not_found', 'A commit is named by its 40 hexadecimal characters, in lower case.');
            }

            // Read again: another sync may have switched while this one waited.
            $current = $store->active();
            $active = $current['commit'] ?? null;

            if ($active === $commit) {
                return new Outcome(Outcome::CURRENT, $commit);
            }

            $before = $active === null ? null : $store->manifest($active);
            $manifest = $this->fetch($host, $store, $commit, $active, $before);

            $store->activate($commit, $active, now()->toIso8601String());
        } catch (SyncFailed $e) {
            $this->app->make('log')->warning('Nera: the content was not fetched, what was live stays live. '.$e->getMessage(), ['reason' => $e->reason, 'commit' => $commit]);
            $this->app->make('events')->dispatch(new ContentSyncFailed($e->reason, $e->getMessage(), $commit, $active));

            return new Outcome(Outcome::FAILED, $commit, $e->getMessage());
        } finally {
            $lock?->release();
        }

        // From here on the new state is live; nothing below may undo that.
        if ($active !== null && $before !== null) {
            $this->nera->forget($active, $before['pages']);

            // Read here: its files may be gone below.
            $index = $this->nera->index($active);
            $before['list'] = $index['pages'];
            $before['stacks'] = $index['stacks'];
        }

        // Before the event: who empties a CDN there finds the new files.
        $this->export();

        $this->tidy($store, $commit, $active);

        $shas = fn (array $assets): array => array_map(fn (array $asset): string => $asset['sha'], $assets);
        $assets = [];

        foreach ($this->changes($shas($before['assets'] ?? []), $shas($manifest['assets'])) as $path => $change) {
            $assets[] = ['path' => (string) $path, 'change' => $change];
        }

        $this->app->make('events')->dispatch(new ContentUpdated($commit, $active, $this->pages($before, $manifest), $assets, $this->stacks($before, $manifest)));

        $this->report($commit);

        return new Outcome(Outcome::SWITCHED, $commit);
    }

    /**
     * Stores every page and every allowed asset of the commit below
     * `nera/<commit>/` and returns what lies there.
     *
     * @param  ?Manifest  $before
     * @return Manifest
     *
     * @throws SyncFailed
     */
    private function fetch(Host $host, Store $store, string $commit, ?string $active, ?array $before): array
    {
        try {
            $appYaml = $this->nera->appYaml();
            $lang = $this->nera->lang();
        } catch (InvalidConfiguration $e) {
            throw new SyncFailed('configuration', $e->getMessage());
        }

        $files = [];

        foreach ([Store::PAGES => $appYaml->pages, Store::ASSETS => $appYaml->assets] as $kind => $folder) {
            foreach ($host->files($commit, $folder) as $file) {
                $path = $file['path'];

                if (str_starts_with($path, '/') || preg_match('~(^|/)\.\.(/|$)|\x00~', $path) === 1) {
                    throw new SyncFailed('content', 'The Git host named a path that leaves its folder.');
                }

                // What is no page and no allowed asset is not there for the package.
                if (! Path::valid($path) || ($kind === Store::PAGES ? ! str_ends_with($path, '.md') : ! Assets::allowed($path))) {
                    continue;
                }

                if ($file['size'] !== null && $file['size'] > $this->fileBytes) {
                    throw new SyncFailed('content', "{$folder}/{$path} is larger than {$this->fileBytes} bytes.");
                }

                $files[] = [$kind, $folder, $path, $file['sha']];
            }
        }

        if (count($files) > $this->files) {
            throw new SyncFailed('content', "The content folder and the asset folder hold more than {$this->files} files.");
        }

        try {
            return $this->store($host, $store, $commit, $active, $before, $files, $appYaml->pages, $lang);
        } catch (SyncFailed $e) {
            // Half a state is none.
            $store->forget($commit);

            throw $e;
        }
    }

    /**
     * @param  ?Manifest  $before
     * @param  list<array{Store::PAGES|Store::ASSETS, string, string, string}>  $files  kind, folder, path below it, hash
     * @return Manifest
     *
     * @throws SyncFailed
     */
    private function store(Host $host, Store $store, string $commit, ?string $active, ?array $before, array $files, string $folder, string $lang): array
    {
        // A try that broke off may have left files of this commit.
        $store->forget($commit);

        $manifest = ['fetched_at' => now()->toIso8601String(), 'pages' => [], 'assets' => [], 'list' => [], 'stacks' => []];
        $pages = [];
        $bytes = 0;

        foreach ($files as [$kind, $in, $path, $sha]) {
            $content = $this->content($host, $store, $kind, $path, $sha, $active, $before);
            $bytes += strlen($content);

            if (strlen($content) > $this->fileBytes) {
                throw new SyncFailed('content', "{$in}/{$path} is larger than {$this->fileBytes} bytes.");
            }

            if ($bytes > $this->bytes) {
                throw new SyncFailed('content', "The content folder and the asset folder hold more than {$this->bytes} bytes.");
            }

            // A script under the name of a picture is not there for the package.
            if ($kind === Store::ASSETS && ! Assets::genuine($path, $content)) {
                continue;
            }

            $store->put($store->path($commit, $kind, $path), $content);

            if ($kind === Store::PAGES) {
                $manifest['pages'][$path] = ['sha' => $sha, 'size' => strlen($content)];
                $pages[$path] = $content;
            } else {
                $size = $this->measure($path, $content);
                $manifest['assets'][$path] = ['sha' => $sha, 'width' => $size[0] ?? null, 'height' => $size[1] ?? null];
            }
        }

        ksort($pages, SORT_STRING);
        $list = PageList::of($pages, $folder, $lang);
        $manifest['list'] = $list->pages;
        $manifest['stacks'] = $list->stacks;

        // The manifest last: with it the state is complete.
        $store->complete($commit, $manifest);

        return $manifest;
    }

    /**
     * The bytes of a file: from the active state when it holds the same
     * blob, else from the host. Either way they are what the commit names.
     *
     * @param  Store::PAGES|Store::ASSETS  $kind
     * @param  ?Manifest  $before
     */
    private function content(Host $host, Store $store, string $kind, string $path, string $sha, ?string $active, ?array $before): string
    {
        if ($active !== null && ($before[$kind][$path]['sha'] ?? null) === $sha) {
            $kept = $store->read($active, $kind, $path);

            if ($kept !== null && $this->blob($kept, $sha) === $sha) {
                return $kept;
            }
        }

        $content = $host->blob($sha, $this->fileBytes);

        if ($this->blob($content, $sha) !== $sha) {
            throw new SyncFailed('host', 'The Git host sent a file that is not the one the commit names.');
        }

        return $content;
    }

    /**
     * The hash Git gives these bytes, in the length of the given one.
     */
    private function blob(string $content, string $like): string
    {
        return hash(strlen($like) === 64 ? 'sha256' : 'sha1', 'blob '.strlen($content)."\0".$content);
    }

    /**
     * Width and height of an image, measured once here: the disk may be far
     * away when a page is shown.
     *
     * @return ?array{int, int}
     */
    private function measure(string $path, string $content): ?array
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf') {
            return null;
        }

        $file = tempnam(sys_get_temp_dir(), 'nera');

        if ($file === false) {
            return null;
        }

        try {
            return file_put_contents($file, $content) === false ? null : Images::measure($file);
        } finally {
            @unlink($file);
        }
    }

    /**
     * @param  ?Manifest  $before
     * @param  Manifest  $after
     * @return list<array{name: string, locale: string, change: 'added'|'modified'|'removed'}>
     */
    private function pages(?array $before, array $after): array
    {
        $pages = [];

        foreach ($this->changes($this->shas($before, 'list'), $this->shas($after, 'list')) as $key => $change) {
            [$locale, $name] = explode("\0", (string) $key, 2);
            $pages[] = ['name' => $name, 'locale' => $locale, 'change' => $change];
        }

        return $pages;
    }

    /**
     * @param  ?Manifest  $before
     * @param  Manifest  $after
     * @return list<array{name: string, locale: string, key: ?string, group: ?string, change: 'added'|'modified'|'removed'}>
     */
    private function stacks(?array $before, array $after): array
    {
        $known = [];

        // The new state last: what a stack is now counts.
        foreach ([...($before['stacks'] ?? []), ...($after['stacks'] ?? [])] as $stack) {
            $known[$stack['locale']."\0".$stack['name']] = $stack;
        }

        $stacks = [];

        foreach ($this->changes($this->shas($before, 'stacks'), $this->shas($after, 'stacks')) as $id => $change) {
            ['name' => $name, 'locale' => $locale, 'key' => $key, 'group' => $group] = $known[$id];
            $stacks[] = ['name' => $name, 'locale' => $locale, 'key' => $key, 'group' => $group, 'change' => $change];
        }

        return $stacks;
    }

    /**
     * The hash of every page or stack of a state, by its language and name.
     *
     * @param  ?Manifest  $manifest
     * @param  'list'|'stacks'  $kind
     * @return array<string, string>
     */
    private function shas(?array $manifest, string $kind): array
    {
        $lang = $this->nera->lang();
        $shas = [];

        foreach ($manifest[$kind] ?? [] as $page) {
            $file = ($page['locale'] === $lang ? '' : $page['locale'].'/').$page['name'].'.md';
            $shas[$page['locale']."\0".$page['name']] = $manifest['pages'][$file]['sha'] ?? '';
        }

        return $shas;
    }

    /**
     * @param  array<string, string>  $before  name => hash
     * @param  array<string, string>  $after
     * @return array<string, 'added'|'modified'|'removed'> name => what happened to it
     */
    private function changes(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $name => $sha) {
            if (! isset($before[$name])) {
                $changes[$name] = 'added';
            } elseif ($before[$name] !== $sha) {
                $changes[$name] = 'modified';
            }
        }

        foreach (array_diff_key($before, $after) as $name => $sha) {
            $changes[$name] = 'removed';
        }

        return $changes;
    }

    /**
     * Removes every state but the newest: the active one, the one before it
     * and the newest of the rest.
     */
    private function tidy(Store $store, string $commit, ?string $previous): void
    {
        $keep = array_values(array_filter([$commit, $previous]));
        $rest = [];

        foreach (array_diff($store->commits(), $keep) as $other) {
            $rest[$other] = $store->manifest($other)['fetched_at'] ?? '';
        }

        arsort($rest, SORT_STRING);

        foreach (array_keys($rest) as $other) {
            if ($rest[$other] !== '' && count($keep) < self::KEEP) {
                $keep[] = $other;
            } else {
                $store->forget((string) $other);
            }
        }
    }

    /**
     * Writes the static export anew, if a route is marked or old files lie
     * there. When that fails no file stays, and Laravel answers every page.
     */
    private function export(): void
    {
        $log = $this->app->make('log');

        try {
            $exporter = $this->app->make(Exporter::class);

            if ($exporter->marked() === [] && ! $exporter->exists()) {
                return;
            }
        } catch (Throwable $e) {
            $log->warning('Nera: the static export could not be looked at. '.$e->getMessage());

            return;
        }

        try {
            $result = $exporter->run();

            foreach ([...$result->errors, ...array_map(fn (string $address, string $reason): string => "{$address} is not exported: {$reason}.", array_keys($result->failed), $result->failed)] as $message) {
                $log->warning('Nera: static export. '.$message);
            }
        } catch (Throwable $e) {
            try {
                $exporter->clear();
                $log->warning('Nera: the static export failed, so its folder was removed and Laravel answers every page. '.$e->getMessage());
            } catch (Throwable $again) {
                $log->error('Nera: the static export failed and public/'.Exporter::FOLDER.'/ could not be removed. The web server may deliver old pages from it. '.$e->getMessage().' '.$again->getMessage());
            }
        }
    }

    private function report(string $commit): void
    {
        $url = $this->app->make('config')->get('nera.report.url');

        if (! is_string($url) || $url === '') {
            return;
        }

        try {
            ReportCommit::dispatch($commit);
        } catch (Throwable $e) {
            // With the queue driver `sync` the report runs here. It may fail;
            // the switch has happened.
            $this->app->make('log')->warning('Nera: the report to Nera Pro failed. '.$e->getMessage());
        }
    }

    /**
     * @throws SyncFailed
     */
    private function lock(): ?Lock
    {
        try {
            $cache = $this->app->make('cache')->store();
        } catch (Throwable) {
            return null;
        }

        if (! $cache->getStore() instanceof LockProvider) {
            return null;
        }

        $lock = $cache->getStore()->lock(self::LOCK, 900);

        try {
            $lock->block(60);
        } catch (LockTimeoutException) {
            throw new SyncFailed('storage', 'Another sync is still running.');
        }

        return $lock;
    }
}
