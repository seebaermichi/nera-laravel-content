<?php

namespace NeraStatic\LaravelContent\Live;

use RuntimeException;

/**
 * Why a sync ended without a switch. The reason is one of the values of
 * `ContentSyncFailed::$reason`.
 *
 * @internal
 */
final class SyncFailed extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
