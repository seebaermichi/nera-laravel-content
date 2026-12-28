<?php

namespace NeraStatic\LaravelContent;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The message to Nera Pro: which commit is live.
 *
 * @internal
 */
final class Report
{
    private const SECONDS = 5;

    /**
     * Posts the message, signed. Returns the status of the answer, or null
     * when Nera Pro could not be reached.
     *
     * @param  array{commit: string, source: string, branch: ?string, content_tree: ?string, package: string}  $body
     */
    public static function post(string $url, string $secret, array $body): ?int
    {
        $time = (string) now()->getTimestamp();
        $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES);

        try {
            return Http::timeout(self::SECONDS)
                ->connectTimeout(self::SECONDS)
                // A redirect would turn the report into a GET of another page.
                ->withoutRedirecting()
                ->withUserAgent('nera-laravel-content/'.Nera::version())
                ->withHeaders([
                    'X-Nera-Timestamp' => $time,
                    'X-Nera-Signature' => 'sha256='.hash_hmac('sha256', $time.'.'.$json, $secret),
                ])
                ->withBody($json, 'application/json')
                ->post($url)
                ->status();
        } catch (ConnectionException) {
            return null;
        }
    }
}
