<?php

namespace NeraStatic\LaravelContent\Live;

/**
 * gitlab.com or a GitLab of one's own, over its REST interface.
 *
 * @internal
 */
final class GitLab extends Host
{
    private const PER_PAGE = 100;

    public function __construct(
        /** Like `https://gitlab.com`, without a slash at the end. */
        private readonly string $address,
        private readonly string $repository,
        private readonly string $token,
    ) {}

    public function head(string $branch): string
    {
        $data = $this->json($this->get($this->url('repository/branches/'.rawurlencode($branch))));

        return $this->hash(data_get($data, 'commit.id'));
    }

    public function files(string $commit, string $folder): array
    {
        // The listing answers 404 for an unknown commit and for a missing
        // folder alike, so the commit is asked for first.
        $this->get($this->url('repository/commits/'.$commit));

        $files = [];
        $query = ['ref' => $commit, 'path' => $folder, 'recursive' => 'true', 'per_page' => (string) self::PER_PAGE, 'pagination' => 'keyset'];

        for ($entries = 0; ; $entries += self::PER_PAGE) {
            if ($entries > self::ENTRIES) {
                throw new SyncFailed('content', 'The folder holds more files than the package reads.');
            }

            try {
                $response = $this->get($this->url('repository/tree'), $query);
            } catch (SyncFailed $e) {
                if ($e->reason === 'not_found') {
                    return [];
                }

                throw $e;
            }

            foreach ($this->json($response) as $entry) {
                if (! is_array($entry) || ($entry['type'] ?? null) !== 'blob' || ! in_array($entry['mode'] ?? null, ['100644', '100755'], true)) {
                    continue;
                }

                $path = $entry['path'] ?? null;

                if (! is_string($path) || ! str_starts_with($path, $folder.'/')) {
                    continue;
                }

                $files[] = ['path' => substr($path, strlen($folder) + 1), 'sha' => $this->hash($entry['id'] ?? null), 'size' => null];
            }

            // The next page by its token or its number only: no address from
            // an answer is ever called with the token.
            if (preg_match('/<[^>]*[?&]page_token=([^&>]+)[^>]*>\s*;\s*rel="next"/', $response->header('Link'), $next) === 1) {
                $query = ['page_token' => rawurldecode($next[1])] + $query;
                unset($query['page']);
            } elseif (ctype_digit($response->header('X-Next-Page'))) {
                $query = ['page' => $response->header('X-Next-Page')] + $query;
            } else {
                return $files;
            }
        }
    }

    public function blob(string $sha, int $limit): string
    {
        return $this->get($this->url('repository/blobs/'.$sha.'/raw'), limit: $limit)->body();
    }

    public function ahead(string $branch): ?int
    {
        try {
            $default = $this->json($this->get($this->url('')))['default_branch'] ?? null;

            if (! is_string($default) || $default === '') {
                return null;
            }

            if ($default === $branch) {
                return 0;
            }

            $commits = $this->json($this->get($this->url('repository/compare'), ['from' => $default, 'to' => $branch]))['commits'] ?? null;
        } catch (SyncFailed) {
            return null;
        }

        return is_array($commits) ? count($commits) : null;
    }

    protected function headers(): array
    {
        return ['PRIVATE-TOKEN' => $this->token, 'Accept' => 'application/json'];
    }

    private function url(string $path): string
    {
        return rtrim($this->address.'/api/v4/projects/'.rawurlencode($this->repository).'/'.$path, '/');
    }
}
