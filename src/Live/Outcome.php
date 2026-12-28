<?php

namespace NeraStatic\LaravelContent\Live;

/**
 * How a sync ended.
 *
 * @internal
 */
final class Outcome
{
    /** The commit is active now. */
    public const SWITCHED = 'switched';

    /** The commit was active already. */
    public const CURRENT = 'current';

    /** Nothing is fetched here: the source is the release, or a test runs. */
    public const OFF = 'off';

    /** The old state stays. */
    public const FAILED = 'failed';

    public function __construct(
        public readonly string $status,
        public readonly ?string $commit = null,
        public readonly ?string $message = null,
    ) {}
}
