<?php

namespace NeraStatic\LaravelContent\Live;

/**
 * github.com over its REST interface.
 *
 * @internal
 */
final class GitHub extends Host
{
    private const API = 'https://api.github.com';

    public function __construct(private readonly string $repository, private readonly string $token) {}

    public function head(string $branch): string
    {
        $ref = $this->json($this->get($this->url('git/ref/heads/'.$this->segments($branch))));

        return $this->hash(data_get($ref, 'object.sha'));
    }

    public function files(string $commit, string $folder): array
    {
        // Down to the folder first: the whole tree of an app may be longer
        // than the host lists in one answer.
        $sha = $commit;

        foreach (explode('/', $folder) as $segment) {
            $next = null;

            foreach ($this->tree($sha, false) as $entry) {
                if (($entry['path'] ?? null) === $segment && ($entry['type'] ?? null) === 'tree') {
                    $next = $this->hash($entry['sha'] ?? null);
                }
            }

            if ($next === null) {
                return [];
            }

            $sha = $next;
        }

        $files = [];

        foreach ($this->tree($sha, true) as $entry) {
            if (($entry['type'] ?? null) !== 'blob' || ! in_array($entry['mode'] ?? null, ['100644', '100755'], true) || ! is_string($entry['path'] ?? null)) {
                continue;
            }

            $files[] = [
                'path' => $entry['path'],
                'sha' => $this->hash($entry['sha'] ?? null),
                'size' => is_int($entry['size'] ?? null) ? $entry['size'] : null,
            ];
        }

        return $files;
    }

    public function blob(string $sha, int $limit): string
    {
        return $this->get($this->url('git/blobs/'.$sha), [], ['Accept' => 'application/vnd.github.raw+json'], $limit)->body();
    }

    public function ahead(string $branch): ?int
    {
        try {
            $default = $this->json($this->get(self::API.'/repos/'.$this->repository))['default_branch'] ?? null;

            if (! is_string($default) || $default === '') {
                return null;
            }

            if ($default === $branch) {
                return 0;
            }

            $ahead = $this->json($this->get($this->url('compare/'.$this->segments($default).'...'.$this->segments($branch))))['ahead_by'] ?? null;
        } catch (SyncFailed) {
            return null;
        }

        return is_int($ahead) ? $ahead : null;
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ];
    }

    /**
     * @return list<array<mixed>>
     */
    private function tree(string $sha, bool $recursive): array
    {
        // 422: no such object; 409: the repository is empty.
        $tree = $this->json($this->get($this->url('git/trees/'.$sha), $recursive ? ['recursive' => '1'] : [], missing: [404, 409, 422]));

        if (($tree['truncated'] ?? false) !== false) {
            throw new SyncFailed('content', 'The folder holds more files than the Git host lists.');
        }

        return array_values(array_filter(is_array($tree['tree'] ?? null) ? $tree['tree'] : [], is_array(...)));
    }

    private function url(string $path): string
    {
        return self::API.'/repos/'.$this->repository.'/'.$path;
    }
}
