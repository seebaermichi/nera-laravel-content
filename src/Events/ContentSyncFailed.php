<?php

namespace NeraStatic\LaravelContent\Events;

/**
 * The content branch could not be fetched; what was live stays live
 * (`source: branch`).
 */
final class ContentSyncFailed
{
    public function __construct(
        /**
         * `configuration`, `unauthorized`, `not_found`, `host`, `content`,
         * `storage` or `unauthorized_delivery`.
         */
        public readonly string $reason,
        /** For a log, never for visitors. */
        public readonly string $message,
        /** The commit that was to be fetched, when it is known. */
        public readonly ?string $commit,
        /** What stays active; null without a state. */
        public readonly ?string $activeCommit,
    ) {}
}
