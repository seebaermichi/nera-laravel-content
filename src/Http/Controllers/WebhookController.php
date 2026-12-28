<?php

namespace NeraStatic\LaravelContent\Http\Controllers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use NeraStatic\LaravelContent\Events\ContentSyncFailed;
use NeraStatic\LaravelContent\Exceptions\InvalidConfiguration;
use NeraStatic\LaravelContent\Jobs\SyncContent;
use NeraStatic\LaravelContent\Live\Store;
use NeraStatic\LaravelContent\Nera;

/**
 * `POST /nera/webhook`: the Git host says that the content branch moved.
 *
 * @internal
 */
final class WebhookController
{
    /** The beginning of a signing token of GitLab. */
    private const SIGNING_TOKEN = 'whsec_';

    /** A signed delivery of GitLab is taken this many seconds before and after its time stamp. */
    private const TOLERANCE = 300;

    /** GitHub lists no more commits than this in a delivery. */
    private const GITHUB_COMMITS = 2048;

    public function __invoke(Request $request, Nera $nera, Dispatcher $events): Response
    {
        $github = config('nera.host') === 'github';

        // Before any look at the body.
        if (! $this->authentic($request, config('nera.webhook_secret'), $github)) {
            $events->dispatch(new ContentSyncFailed(
                'unauthorized_delivery',
                'A delivery to the webhook did not carry the secret of config/nera.php.',
                null,
                $nera->active()['commit'] ?? null,
            ));

            return new Response('', 403);
        }

        // Never an error for what is only not needed: a host turns a hook
        // off that keeps failing.
        if (! $this->heeded($request, $nera, $github)) {
            return new Response('', 204);
        }

        // The delivery only says that the branch moved. The job fetches its
        // head, so deliveries in any order end at the newest state.
        SyncContent::dispatch();

        return new Response('', 202);
    }

    private function authentic(Request $request, mixed $secret, bool $github): bool
    {
        if (! is_string($secret) || $secret === '') {
            return false;
        }

        // The kind of secret decides, never the headers of the delivery: an
        // app with a signing token takes nothing but a signature.
        if (! $github && str_starts_with($secret, self::SIGNING_TOKEN)) {
            return $this->signed($request, $secret);
        }

        $given = $request->headers->get($github ? 'X-Hub-Signature-256' : 'X-Gitlab-Token');

        if (! is_string($given)) {
            return false;
        }

        return hash_equals($github ? 'sha256='.hash_hmac('sha256', $request->getContent(), $secret) : $secret, $given);
    }

    /**
     * A delivery GitLab signed with a signing token, as Standard Webhooks
     * has it: HMAC-SHA256 over id, time stamp and body, with the key that
     * follows `whsec_` in base64.
     */
    private function signed(Request $request, string $token): bool
    {
        $key = base64_decode(substr($token, strlen(self::SIGNING_TOKEN)), true);
        $id = $request->headers->get('webhook-id');
        $time = $request->headers->get('webhook-timestamp');
        $signatures = $request->headers->get('webhook-signature');

        if (! is_string($key) || $key === '' || ! is_string($id) || $id === '' || ! is_string($time) || ! ctype_digit($time) || ! is_string($signatures)) {
            return false;
        }

        // A delivery somebody recorded is not taken later.
        if (abs(now()->getTimestamp() - (int) $time) > self::TOLERANCE) {
            return false;
        }

        $expected = 'v1,'.base64_encode(hash_hmac('sha256', "{$id}.{$time}.{$request->getContent()}", $key, true));

        foreach (explode(' ', $signatures) as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the delivery is a push to the content branch that touches the content. */
    private function heeded(Request $request, Nera $nera, bool $github): bool
    {
        if ($github ? $request->headers->get('X-GitHub-Event') !== 'push' : $request->headers->get('X-Gitlab-Event') !== 'Push Hook') {
            return false;
        }

        $push = json_decode($request->getContent(), true);
        $repository = config('nera.repository');
        $branch = config('nera.branch');

        if (! is_array($push) || ! is_string($repository) || ! is_string($branch)) {
            return false;
        }

        $named = $github ? data_get($push, 'repository.full_name') : data_get($push, 'project.path_with_namespace');
        $after = $push['after'] ?? null;

        if (! is_string($named) || strcasecmp($named, $repository) !== 0
            || ($push['ref'] ?? null) !== 'refs/heads/'.$branch
            || ($push['deleted'] ?? false) === true
            // A deleted branch names a commit of zeros.
            || ! Store::commit($after) || trim($after, '0') === '') {
            return false;
        }

        return $this->touches($push, $nera, $github);
    }

    /**
     * Whether the push changed a file of the content folder or the asset
     * folder. A delivery that cannot say so reliably counts as one that did.
     *
     * @param  array<mixed>  $push
     */
    private function touches(array $push, Nera $nera, bool $github): bool
    {
        $commits = $push['commits'] ?? null;

        // GitLab does not show a forced push, so each of its pushes counts.
        if (! $github || ($push['forced'] ?? false) !== false || ! is_array($commits) || $commits === [] || count($commits) >= self::GITHUB_COMMITS) {
            return true;
        }

        try {
            $appYaml = $nera->appYaml();
        } catch (InvalidConfiguration) {
            // The sync says what is wrong with the file.
            return true;
        }

        foreach ($commits as $commit) {
            foreach (['added', 'modified', 'removed'] as $change) {
                $paths = is_array($commit) ? ($commit[$change] ?? null) : null;

                if (! is_array($paths)) {
                    return true;
                }

                foreach ($paths as $path) {
                    if (is_string($path) && (str_starts_with($path, $appYaml->pages.'/') || str_starts_with($path, $appYaml->assets.'/'))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
