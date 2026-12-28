<?php

namespace NeraStatic\LaravelContent\Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A Git host made up for a test: GitHub or GitLab, with one repository whose
 * commits are given as path => content. It answers what the real interface
 * answers, as far as the package asks.
 */
final class FakeHost
{
    public const REPOSITORY = 'acme/app';

    public const TOKEN = 'read-token';

    public const GITLAB = 'https://gitlab.com';

    /** The head of the content branch, null when there is no such branch. */
    public ?string $head = null;

    /** By how many commits the content branch is ahead of `main`. */
    public int $ahead = 0;

    /** @var list<string> the blobs the host fails to send, by their hash */
    public array $broken = [];

    /** @var array<string, string> blob hash => other bytes the host sends for it */
    public array $forged = [];

    /** @var array<string, string> path => mode, for what is no regular file */
    public array $modes = [];

    /** @var array<string, int> path => the size the listing claims (GitHub) */
    public array $sizes = [];

    /** @var array<string, list<string>> folder => paths below it the listing names on top */
    public array $extra = [];

    /** Whether the listing says that it is cut off (GitHub). */
    public bool $truncated = false;

    /** How many entries one page of a listing holds (GitLab). */
    public int $perPage = 2;

    /** @var array<string, array<string, string>> */
    private array $commits = [];

    /** @var array<string, array{string, string}> tree hash => commit and folder */
    private array $trees = [];

    public function __construct(private readonly string $kind = 'github')
    {
        Http::preventStrayRequests();
        Http::fake(fn (Request $request): ?PromiseInterface => $this->answer($request));
    }

    public static function blob(string $content): string
    {
        return sha1('blob '.strlen($content)."\0".$content);
    }

    /**
     * A commit with these files, now the head of the content branch.
     *
     * @param  array<string, string>  $files  path from the repository root => content
     */
    public function commit(array $files): string
    {
        $commit = sha1(serialize($files).count($this->commits));
        $this->commits[$commit] = $files;

        return $this->head = $commit;
    }

    /**
     * How often the host was asked for the bytes of a file.
     */
    public function downloads(): int
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/blobs/'))->count();
    }

    private function answer(Request $request): ?PromiseInterface
    {
        $url = $request->url();
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        if ($this->kind === 'github' && str_starts_with($url, 'https://api.github.com/repos/'.self::REPOSITORY)) {
            return $request->header('Authorization') === ['Bearer '.self::TOKEN]
                ? $this->github(substr($path, strlen('/repos/'.self::REPOSITORY)), $query)
                : Http::response(['message' => 'Bad credentials'], 401);
        }

        $project = '/api/v4/projects/'.rawurlencode(self::REPOSITORY);

        if ($this->kind === 'gitlab' && str_starts_with($url, self::GITLAB.$project)) {
            return $request->header('PRIVATE-TOKEN') === [self::TOKEN]
                ? $this->gitlab(substr($path, strlen($project)), $query)
                : Http::response(['message' => '401 Unauthorized'], 401);
        }

        // Another repository of the same host is one the token does not see.
        return str_starts_with($url, $this->kind === 'github' ? 'https://api.github.com/' : self::GITLAB.'/') ? $this->missing() : null;
    }

    /**
     * @param  array<mixed>  $query
     */
    private function github(string $path, array $query): PromiseInterface
    {
        if ($path === '') {
            return Http::response(['default_branch' => 'main']);
        }

        if ($path === '/compare/main...content') {
            return Http::response(['ahead_by' => $this->ahead]);
        }

        if ($path === '/git/ref/heads/content') {
            return $this->head === null ? $this->missing() : Http::response(['object' => ['type' => 'commit', 'sha' => $this->head]]);
        }

        if (str_starts_with($path, '/git/blobs/')) {
            return $this->bytes(substr($path, strlen('/git/blobs/')));
        }

        if (! str_starts_with($path, '/git/trees/')) {
            return $this->missing();
        }

        $sha = substr($path, strlen('/git/trees/'));
        [$commit, $folder] = isset($this->commits[$sha]) ? [$sha, ''] : ($this->trees[$sha] ?? [null, '']);

        if ($commit === null) {
            return $this->missing();
        }

        $entries = [];

        foreach ($this->below($commit, $folder) as $file => $content) {
            if (isset($query['recursive']) || ! str_contains($file, '/')) {
                $whole = ltrim($folder.'/'.$file, '/');
                $entries[$file] = ['path' => $file, 'mode' => $this->modes[$whole] ?? '100644', 'type' => 'blob', 'sha' => self::blob($content), 'size' => $this->sizes[$whole] ?? strlen($content)];

                continue;
            }

            $name = explode('/', $file)[0];
            $tree = sha1("tree {$commit} {$folder}/{$name}");
            $this->trees[$tree] = [$commit, ltrim($folder.'/'.$name, '/')];
            $entries[$name] = ['path' => $name, 'mode' => '040000', 'type' => 'tree', 'sha' => $tree];
        }

        foreach (isset($query['recursive']) ? ($this->extra[$folder] ?? []) : [] as $file) {
            $entries[$file] = ['path' => $file, 'mode' => '100644', 'type' => 'blob', 'sha' => self::blob('extra'), 'size' => 5];
        }

        return Http::response(['sha' => $sha, 'tree' => array_values($entries), 'truncated' => $this->truncated]);
    }

    /**
     * @param  array<mixed>  $query
     */
    private function gitlab(string $path, array $query): PromiseInterface
    {
        if ($path === '') {
            return Http::response(['default_branch' => 'main']);
        }

        if ($path === '/repository/compare') {
            return Http::response(['commits' => array_fill(0, $this->ahead, ['id' => 'x'])]);
        }

        if ($path === '/repository/branches/content') {
            return $this->head === null ? $this->missing() : Http::response(['name' => 'content', 'commit' => ['id' => $this->head]]);
        }

        if (str_starts_with($path, '/repository/commits/')) {
            return isset($this->commits[substr($path, strlen('/repository/commits/'))]) ? Http::response(['id' => 'x']) : $this->missing();
        }

        if (preg_match('~^/repository/blobs/([0-9a-f]+)/raw$~', $path, $blob) === 1) {
            return $this->bytes($blob[1]);
        }

        if ($path !== '/repository/tree' || ! isset($this->commits[$query['ref'] ?? ''])) {
            return $this->missing();
        }

        $folder = (string) $query['path'];
        $entries = [];

        foreach ($this->below((string) $query['ref'], $folder) as $file => $content) {
            $entries[] = ['id' => self::blob($content), 'name' => basename($file), 'type' => 'blob', 'path' => $folder.'/'.$file, 'mode' => $this->modes[$folder.'/'.$file] ?? '100644'];
        }

        foreach ($this->extra[$folder] ?? [] as $file) {
            $entries[] = ['id' => self::blob('extra'), 'name' => basename($file), 'type' => 'blob', 'path' => $folder.'/'.$file, 'mode' => '100644'];
        }

        if ($entries === []) {
            return $this->missing();
        }

        $from = (int) ($query['page_token'] ?? 0);
        $next = $from + $this->perPage;
        $address = self::GITLAB.'/api/v4/projects/'.rawurlencode(self::REPOSITORY).'/repository/tree?'.http_build_query(['page_token' => $next] + $query);

        return Http::response(array_slice($entries, $from, $this->perPage), 200, $next < count($entries) ? ['Link' => "<{$address}>; rel=\"next\""] : []);
    }

    /**
     * The files of a commit below a folder, path from that folder => content.
     *
     * @return array<string, string>
     */
    private function below(string $commit, string $folder): array
    {
        $files = [];

        foreach ($this->commits[$commit] as $path => $content) {
            if ($folder === '') {
                $files[$path] = $content;
            } elseif (str_starts_with($path, $folder.'/')) {
                $files[substr($path, strlen($folder) + 1)] = $content;
            }
        }

        return $files;
    }

    private function bytes(string $sha): PromiseInterface
    {
        if (in_array($sha, $this->broken, true)) {
            return Http::response('Server error', 500);
        }

        if (isset($this->forged[$sha])) {
            return Http::response($this->forged[$sha]);
        }

        foreach ($this->commits as $files) {
            foreach ($files as $content) {
                if (self::blob($content) === $sha) {
                    return Http::response($content);
                }
            }
        }

        return $sha === self::blob('extra') ? Http::response('extra') : $this->missing();
    }

    private function missing(): PromiseInterface
    {
        return Http::response(['message' => 'Not Found'], 404);
    }
}
