<?php

namespace NeraStatic\LaravelContent\Live;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use NeraStatic\LaravelContent\Nera;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * The Git host of the repository, read only: the head of a branch, the files
 * of a folder at a commit, one file.
 *
 * @internal
 */
abstract class Host
{
    private const SECONDS = 30;

    private const CONNECT_SECONDS = 10;

    /** A listing longer than this is not read to its end. */
    protected const ENTRIES = 20_000;

    /**
     * The host `config/nera.php` names.
     *
     * @throws SyncFailed with `configuration` when a key is missing or wrong
     */
    public static function make(mixed $host, mixed $repository, mixed $token): self
    {
        foreach (['host' => $host, 'repository' => $repository, 'token' => $token] as $key => $value) {
            if (! is_string($value) || trim($value) === '') {
                throw new SyncFailed('configuration', "config/nera.php, key `{$key}`: is not set.");
            }
        }

        /** @var string $host */
        /** @var string $repository */
        /** @var string $token */
        if (preg_match('~^[\w.-]+(/[\w.-]+)+$~D', $repository) !== 1 || str_contains($repository, '..')) {
            throw new SyncFailed('configuration', 'config/nera.php, key `repository`: must be `owner/name`, at GitLab the path with its namespace.');
        }

        if ($host === 'github') {
            return new GitHub($repository, $token);
        }

        if ($host === 'gitlab') {
            return new GitLab('https://gitlab.com', $repository, $token);
        }

        if (preg_match('~^https?://[^\s/?#]+(/[^\s?#]*)?$~iD', $host) !== 1) {
            throw new SyncFailed('configuration', 'config/nera.php, key `host`: must be `github`, `gitlab` or the address of a GitLab, like `https://gitlab.example.com`.');
        }

        return new GitLab(rtrim($host, '/'), $repository, $token);
    }

    /**
     * The commit at the head of a branch.
     *
     * @throws SyncFailed
     */
    abstract public function head(string $branch): string;

    /**
     * Every regular file below a folder at a commit, with its path from that
     * folder. Links and submodules are no files. A folder that is missing is
     * empty.
     *
     * @return list<array{path: string, sha: string, size: ?int}>
     *
     * @throws SyncFailed
     */
    abstract public function files(string $commit, string $folder): array;

    /**
     * The bytes of a file by the hash of its blob.
     *
     * @throws SyncFailed with `content` when it is larger than the limit
     */
    abstract public function blob(string $sha, int $limit): string;

    /**
     * By how many commits a branch is ahead of the default branch, or null
     * when the host does not say.
     */
    abstract public function ahead(string $branch): ?int;

    /**
     * @return array<string, string>
     */
    abstract protected function headers(): array;

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @param  list<int>  $missing  the statuses that mean "this does not exist"
     *
     * @throws SyncFailed
     */
    protected function get(string $url, array $query = [], array $headers = [], ?int $limit = null, array $missing = [404]): Response
    {
        try {
            $response = Http::timeout(self::SECONDS)
                ->connectTimeout(self::CONNECT_SECONDS)
                // A redirect would carry the token to another address.
                ->withoutRedirecting()
                ->withUserAgent('nera-laravel-content/'.Nera::version())
                ->withHeaders([...$this->headers(), ...$headers])
                ->withOptions($limit === null ? [] : ['on_headers' => function (ResponseInterface $response) use ($limit): void {
                    if ((int) $response->getHeaderLine('Content-Length') > $limit) {
                        throw new SyncFailed('content', 'A file is larger than the limit.');
                    }
                }])
                ->get($url, $query);
        } catch (Throwable $e) {
            for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof SyncFailed) {
                    throw $cause;
                }
            }

            throw new SyncFailed('host', 'The Git host could not be reached.');
        }

        $status = $response->status();

        if ($response->successful()) {
            return $response;
        }

        // GitHub answers 403 for a used-up rate limit as well.
        $throttled = $status === 429 || ($status === 403 && $response->header('X-RateLimit-Remaining') === '0');

        throw match (true) {
            $throttled => new SyncFailed('host', 'The Git host allows no more requests for now.'),
            $status === 401, $status === 403 => new SyncFailed('unauthorized', "The Git host refused the token (HTTP {$status})."),
            in_array($status, $missing, true) => new SyncFailed('not_found', 'The Git host does not know the repository, the branch or the commit.'),
            default => new SyncFailed('host', "The Git host answered with HTTP {$status}."),
        };
    }

    /**
     * @return array<mixed>
     *
     * @throws SyncFailed
     */
    protected function json(Response $response): array
    {
        $data = $response->json();

        return is_array($data) ? $data : throw new SyncFailed('host', 'The Git host answered with something that is no JSON.');
    }

    /**
     * @throws SyncFailed
     */
    protected function hash(mixed $value): string
    {
        return is_string($value) && preg_match('/^(?:[0-9a-f]{40}|[0-9a-f]{64})$/D', $value) === 1
            ? $value
            : throw new SyncFailed('host', 'The Git host named something that is no hash.');
    }

    /**
     * Each segment of a branch or a path, encoded for an address.
     */
    protected function segments(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
