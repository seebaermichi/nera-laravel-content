<?php

namespace NeraStatic\LaravelContent\Export;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use NeraStatic\LaravelContent\Http\Controllers\PagesController;
use NeraStatic\LaravelContent\Nera;
use NeraStatic\LaravelContent\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The static export: every address of a route marked with `neraStatic()`,
 * rendered once as a guest and stored as an HTML file below
 * `public/nera-static/`, where the web server finds it without PHP.
 *
 * The old files go first, so no file is ever older than the content.
 *
 * @internal
 */
final class Exporter
{
    /** The folder in `public/`. Nothing is ever written outside of it. */
    public const FOLDER = 'nera-static';

    /** The key of the route action that holds the mark and its parameter values. */
    public const ACTION = 'nera_static';

    /** The file of an address, in a folder named like it: `/info/help` is `info/help/index.html`. */
    private const FILE = 'index.html';

    /** A segment of an address longer than this is no file name. */
    private const SEGMENT_BYTES = 250;

    public function __construct(private readonly Application $app, private readonly Nera $nera) {}

    /**
     * The routes marked with `neraStatic()`.
     *
     * @return list<Route>
     */
    public function marked(): array
    {
        $marked = [];

        foreach ($this->app->make(Router::class)->getRoutes()->getRoutes() as $route) {
            if (is_array($route->getAction(self::ACTION))) {
                $marked[] = $route;
            }
        }

        return $marked;
    }

    public function folder(): string
    {
        return $this->app->publicPath(self::FOLDER);
    }

    /**
     * Whether anything lies where the web server looks.
     */
    public function exists(): bool
    {
        return is_link($this->folder()) || file_exists($this->folder());
    }

    /**
     * The number of exported pages.
     */
    public function files(): int
    {
        return is_dir($this->folder()) && ! is_link($this->folder())
            ? Finder::create()->files()->in($this->folder())->name(self::FILE)->count()
            : 0;
    }

    /**
     * When the last export began to write, or null without one.
     */
    public function exportedAt(): ?string
    {
        $time = is_link($this->folder()) ? false : @filemtime($this->folder().'/.gitignore');

        return $time === false ? null : Carbon::createFromTimestamp($time)->toIso8601String();
    }

    /**
     * Removes every exported file.
     *
     * @throws ExportFailed
     */
    public function clear(): void
    {
        $lock = $this->lock();

        try {
            $this->remove();
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * Removes the old files and writes every address anew.
     *
     * @throws ExportFailed when nothing could be removed or written
     */
    public function run(): Result
    {
        // The requests of the export start a session of their own in the
        // session store of the app, over the one of a visitor.
        if ($this->app->bound('request') && $this->app->make('request')->hasSession()) {
            throw new ExportFailed('The export does not run in a request with a session. Run it in the console or in a job.');
        }

        $lock = $this->lock();

        try {
            $routes = $this->marked();
            $this->remove();

            if ($routes === []) {
                return new Result;
            }

            $folder = $this->folder();

            // Without the lines below Git would take the pages along.
            if (! @mkdir($folder, 0755, true) || @file_put_contents($folder.'/.gitignore', "*\n") === false) {
                throw new ExportFailed('public/'.self::FOLDER.'/ could not be created.');
            }

            $addresses = [];
            $errors = [];

            foreach ($routes as $route) {
                try {
                    // By address: two routes may name the same one.
                    $addresses += array_fill_keys($this->addresses($route), $route->getAction(PagesController::LAYOUT) !== null);
                } catch (ExportFailed $e) {
                    $errors[] = $e->getMessage();
                }
            }

            [$written, $failed] = $this->render($addresses);

            return new Result(count($routes), $written, $failed, $errors);
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * The addresses of a marked route: one per combination of the values its
     * mark names; of `Route::neraPages()` one per page name.
     *
     * @return list<string> each with a leading slash
     *
     * @throws ExportFailed when the mark does not name them
     */
    private function addresses(Route $route): array
    {
        $uri = '/'.trim($route->uri(), '/');
        $named = "The route {$uri}".($route->getName() === null ? '' : " ({$route->getName()})");

        if (! in_array('GET', $route->methods(), true)) {
            throw new ExportFailed("{$named} is marked with neraStatic() but is no GET route.");
        }

        if ($route->getDomain() !== null) {
            throw new ExportFailed("{$named} is marked with neraStatic() but has a domain, which the export does not know.");
        }

        $collection = $route->getAction(PagesController::LAYOUT) !== null;
        $given = (array) $route->getAction(self::ACTION);
        $paths = [$uri];

        preg_match_all('/\{(\w+)(?::\w+)?(\?)?\}/', $uri, $parameters, PREG_SET_ORDER);

        foreach ($parameters as $parameter) {
            [$token, $name] = $parameter;
            $optional = isset($parameter[2]);

            if ($collection && $name === 'page') {
                $values = array_map(fn (string $page): ?string => $page === 'index' ? null : $page, $this->names());
            } else {
                $values = array_values(is_array($given[$name] ?? null) ? $given[$name] : (isset($given[$name]) ? [$given[$name]] : []));

                foreach ($values as $value) {
                    if ((! is_string($value) && ! is_int($value)) || $value === '') {
                        throw new ExportFailed("{$named}: a value of the parameter {$name} in neraStatic() is no text and no number.");
                    }
                }

                if ($values === [] && ! $optional) {
                    throw new ExportFailed("{$named}: neraStatic() names no values for the parameter {$name}, such as neraStatic(['{$name}' => ['a', 'b']]).");
                }

                $values = $values === [] ? [null] : array_map(strval(...), $values);
            }

            $next = [];

            foreach ($paths as $path) {
                foreach ($values as $value) {
                    $next[] = str_replace($token, $value ?? '', $path);
                }
            }

            $paths = $next;
        }

        // A parameter that was left out leaves its slash.
        return array_values(array_unique(array_map(
            fn (string $path): string => '/'.trim((string) preg_replace('~/{2,}~', '/', $path), '/'),
            $paths,
        )));
    }

    /**
     * Every page name of the content folder, over all languages.
     *
     * @return list<string>
     */
    private function names(): array
    {
        $names = array_values(array_unique(array_column($this->nera->pages(), 'name')));
        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * Sends every address through the app as a guest and stores what is a
     * page for everybody.
     *
     * @param  array<string, bool>  $addresses  address => whether a 404 only says that the page is in no language of this address
     * @return array{list<string>, array<string, string>} the addresses written, and those that are no file with the reason
     */
    private function render(array $addresses): array
    {
        $kernel = $this->app->make(Kernel::class);
        $root = rtrim((string) $this->app->make('config')->get('app.url'), '/') ?: 'http://localhost';
        $before = $this->app->bound('request') ? $this->app->make('request') : null;
        $locale = $this->app->getLocale();
        $written = [];
        $failed = [];

        try {
            foreach ($addresses as $address => $mayMiss) {
                $address = (string) $address;
                $reason = $this->refused($address);

                if ($reason === null) {
                    // Each address as the first one: nobody signed in, the
                    // locale of the app as it started.
                    $this->app->setLocale($locale);
                    $this->app->make('auth')->forgetGuards();

                    $request = Request::create($root.implode('/', array_map(rawurlencode(...), explode('/', $address))));
                    $response = $kernel->handle($request);
                    $reason = $mayMiss && $response->getStatusCode() === 404 ? null : $this->unfit($request, $response);

                    // The session of this request was nobody's. With the file
                    // or the database driver it would lie there until it expires.
                    if ($request->hasSession()) {
                        $request->session()->getHandler()->destroy($request->session()->getId());
                    }

                    if ($mayMiss && $response->getStatusCode() === 404) {
                        continue;
                    }
                }

                if ($reason !== null) {
                    $failed[$address] = $reason;

                    continue;
                }

                $this->write($address, (string) $response->getContent());
                $written[] = $address;
            }
        } finally {
            $this->app->setLocale($locale);

            if ($before !== null) {
                $this->app->instance('request', $before);
                Facade::clearResolvedInstance('request');
            }
        }

        return [$written, $failed];
    }

    /**
     * Why an address has no file, or null.
     */
    private function refused(string $address): ?string
    {
        if ($address === '/') {
            return null;
        }

        if (! Path::valid(substr($address, 1))) {
            return 'the address is no file name: a segment is empty or starts with a dot, or it holds a backslash or a control character';
        }

        foreach (explode('/', $address) as $segment) {
            if ($segment === self::FILE) {
                return 'a segment of the address is named '.self::FILE.', like the file of every exported page';
            }

            if (strlen($segment) > self::SEGMENT_BYTES) {
                return 'a segment of the address is longer than '.self::SEGMENT_BYTES.' bytes';
            }
        }

        return null;
    }

    /**
     * Why a response is no page for everybody, or null.
     */
    private function unfit(Request $request, Response $response): ?string
    {
        if ($response->getStatusCode() !== 200) {
            return 'the app answered with '.$response->getStatusCode().($response->isRedirection() ? ', a redirect' : '');
        }

        $type = strtolower((string) $response->headers->get('Content-Type'));

        if (! str_starts_with($type, 'text/html')) {
            return 'the answer is no HTML'.($type === '' ? '' : " but {$type}");
        }

        $content = $response->getContent();

        if (! is_string($content) || $content === '') {
            return 'the answer has no body, or streams it';
        }

        if ($request->hasSession() && str_contains($content, $request->session()->token())) {
            return 'the page holds the CSRF token of a session, which is valid for one visitor only';
        }

        return null;
    }

    /**
     * @throws ExportFailed
     */
    private function write(string $address, string $content): void
    {
        $folder = $this->folder();
        $directory = $folder.($address === '/' ? '' : $address);
        $file = $directory.'/'.self::FILE;

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new ExportFailed("The folder of {$address} could not be created below public/".self::FOLDER.'/.');
        }

        $root = realpath($folder);
        $real = realpath($directory);

        // A link inside of the folder would lead the file elsewhere.
        if ($root === false || $real === false || ($real !== $root && ! str_starts_with($real, $root.DIRECTORY_SEPARATOR))) {
            throw new ExportFailed("The file of {$address} would lie outside of public/".self::FOLDER.'/.');
        }

        // Beside the file and moved over it: the web server never reads half a page.
        $temporary = $directory.'/.'.bin2hex(random_bytes(6)).'.tmp';

        if (@file_put_contents($temporary, $content) === false || ! @rename($temporary, $file)) {
            @unlink($temporary);

            throw new ExportFailed("The file of {$address} could not be written below public/".self::FOLDER.'/.');
        }
    }

    /**
     * @throws ExportFailed
     */
    private function remove(): void
    {
        $folder = $this->folder();

        if (is_link($folder)) {
            throw new ExportFailed('public/'.self::FOLDER.' is a link. The export writes into a folder of its own only: remove the link.');
        }

        if (! file_exists($folder)) {
            return;
        }

        if (is_dir($folder)) {
            (new Filesystem)->deleteDirectory($folder);
        } else {
            @unlink($folder);
        }

        clearstatcache();

        if (file_exists($folder)) {
            throw new ExportFailed('public/'.self::FOLDER.'/ could not be removed. The web server may still deliver old pages from it.');
        }
    }

    /**
     * One export at a time on this server: a second one would remove what
     * the first one is writing, or leave a page of it behind.
     *
     * @return resource
     *
     * @throws ExportFailed
     */
    private function lock()
    {
        $file = $this->app->storagePath('framework/nera-export.lock');

        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        $lock = @fopen($file, 'c');

        if ($lock === false || ! flock($lock, LOCK_EX)) {
            throw new ExportFailed('storage/framework/nera-export.lock could not be locked.');
        }

        return $lock;
    }

    /**
     * @param  resource  $lock
     */
    private function unlock($lock): void
    {
        try {
            flock($lock, LOCK_UN);
            fclose($lock);
        } catch (Throwable) {
            // Closed already: the lock is gone with it.
        }
    }
}
