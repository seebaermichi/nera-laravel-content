<?php

namespace NeraStatic\LaravelContent;

use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * The local Git repository of the app, read only.
 *
 * @internal
 */
final class Git
{
    private function __construct(private readonly string $path) {}

    /**
     * The repository whose root is this folder, or null: no Git, no
     * repository, or an app in a subfolder of one.
     */
    public static function at(string $path): ?self
    {
        $git = new self($path);
        $prefix = $git->run('rev-parse', '--show-prefix');

        return $prefix !== null && trim($prefix) === '' ? $git : null;
    }

    /**
     * What a Git command prints, or null when it fails.
     */
    public function run(string ...$arguments): ?string
    {
        try {
            $result = Process::path($this->path)->run(['git', '--no-replace-objects', ...array_values($arguments)]);
        } catch (Throwable) {
            return null;
        }

        return $result->successful() ? $result->output() : null;
    }

    /**
     * The full hash of the commit a revision names, or null.
     */
    public function commit(string $revision): ?string
    {
        return $this->hash($revision.'^{commit}');
    }

    /**
     * The hash of a folder in a commit, or null.
     */
    public function tree(string $commit, string $folder): ?string
    {
        return $this->hash($commit.':'.$folder);
    }

    private function hash(string $revision): ?string
    {
        if (str_starts_with($revision, '-')) {
            return null;
        }

        $hash = trim((string) $this->run('rev-parse', '--verify', '--quiet', $revision));

        return $hash === '' ? null : $hash;
    }
}
