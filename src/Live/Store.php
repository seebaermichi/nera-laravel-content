<?php

namespace NeraStatic\LaravelContent\Live;

use Illuminate\Contracts\Filesystem\Filesystem;
use Throwable;

/**
 * The fetched states on the disk: `nera/<commit>/pages/…`,
 * `nera/<commit>/assets/…`, `nera/<commit>/manifest.json`, and
 * `nera/active.json`, which names the state that is live.
 *
 * @internal
 *
 * @phpstan-import-type Stack from \NeraStatic\LaravelContent\Stacks
 *
 * @phpstan-type Active array{commit: string, previous: ?string, switched_at: ?string}
 * @phpstan-type Manifest array{fetched_at: string, pages: array<string, array{sha: string, size: int}>, assets: array<string, array{sha: string, width: ?int, height: ?int}>, list: list<array{name: string, locale: string}>, stacks?: list<Stack>}
 */
final class Store
{
    public const ROOT = 'nera';

    public const PAGES = 'pages';

    public const ASSETS = 'assets';

    private const ACTIVE = self::ROOT.'/active.json';

    public function __construct(public readonly Filesystem $disk) {}

    public static function commit(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{40}$/D', $value) === 1;
    }

    /**
     * The state that is live, or null: none yet, or the disk does not answer.
     *
     * @return ?Active
     */
    public function active(): ?array
    {
        $data = $this->json(self::ACTIVE);

        if ($data === null || ! self::commit($data['commit'] ?? null)) {
            return null;
        }

        return [
            'commit' => $data['commit'],
            'previous' => self::commit($data['previous'] ?? null) ? $data['previous'] : null,
            'switched_at' => is_string($data['switched_at'] ?? null) ? $data['switched_at'] : null,
        ];
    }

    /**
     * What a state holds, or null when it is not complete.
     *
     * @return ?Manifest
     */
    public function manifest(string $commit): ?array
    {
        $data = $this->json(self::ROOT.'/'.$commit.'/manifest.json');

        if ($data === null || ! is_string($data['fetched_at'] ?? null)) {
            return null;
        }

        foreach (['pages', 'assets', 'list'] as $key) {
            if (! is_array($data[$key] ?? null)) {
                return null;
            }
        }

        // Without `stacks` the state was fetched by a version before 1.5.0,
        // and `list` holds the stacks as pages.
        if (isset($data['stacks']) && ! is_array($data['stacks'])) {
            unset($data['stacks']);
        }

        /** @var Manifest $data */
        return $data;
    }

    /**
     * Where a file of a state lies on the disk.
     *
     * @param  self::PAGES|self::ASSETS  $kind
     */
    public function path(string $commit, string $kind, string $path): string
    {
        return self::ROOT.'/'.$commit.'/'.$kind.'/'.$path;
    }

    /**
     * A file of a state, or null when it is not there.
     *
     * @param  self::PAGES|self::ASSETS  $kind
     */
    public function read(string $commit, string $kind, string $path): ?string
    {
        try {
            return $this->disk->get($this->path($commit, $kind, $path));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @throws SyncFailed with `storage`
     */
    public function put(string $path, string $contents): void
    {
        try {
            $written = $this->disk->put($path, $contents);
        } catch (Throwable) {
            $written = false;
        }

        if ($written === false) {
            throw new SyncFailed('storage', "The disk did not take {$path}.");
        }
    }

    /**
     * @param  Manifest  $manifest
     *
     * @throws SyncFailed with `storage`
     */
    public function complete(string $commit, array $manifest): void
    {
        $this->put(self::ROOT.'/'.$commit.'/manifest.json', (string) json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * The switch: from here on every request reads the new state. Written
     * beside the file and moved over it, so no request reads half of it.
     *
     * @throws SyncFailed with `storage`
     */
    public function activate(string $commit, ?string $previous, string $time): void
    {
        $this->put(self::ACTIVE.'.next', (string) json_encode(['commit' => $commit, 'previous' => $previous, 'switched_at' => $time]));

        try {
            $moved = $this->disk->move(self::ACTIVE.'.next', self::ACTIVE);
        } catch (Throwable) {
            $moved = false;
        }

        if ($moved === false) {
            throw new SyncFailed('storage', 'The disk did not take '.self::ACTIVE.'.');
        }
    }

    /**
     * Removes a state, complete or not. Never throws: what stays is removed
     * by a later sync.
     */
    public function forget(string $commit): void
    {
        try {
            $this->disk->deleteDirectory(self::ROOT.'/'.$commit);
        } catch (Throwable) {
            //
        }
    }

    /**
     * The commit of every state that lies on the disk.
     *
     * @return list<string>
     */
    public function commits(): array
    {
        try {
            $folders = $this->disk->directories(self::ROOT);
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter(array_map(basename(...), $folders), self::commit(...)));
    }

    /**
     * @return ?array<mixed>
     */
    private function json(string $path): ?array
    {
        try {
            $data = json_decode((string) $this->disk->get($path), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($data) ? $data : null;
    }
}
