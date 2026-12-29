<?php

namespace NeraStatic\LaravelContent\Events;

/**
 * The content branch was fetched and is live now (`source: branch`).
 */
final class ContentUpdated
{
    /**
     * @param  list<array{name: string, locale: string, change: 'added'|'modified'|'removed'}>  $pages
     * @param  list<array{path: string, change: 'added'|'modified'|'removed'}>  $assets  path below the asset folder
     * @param  list<array{name: string, locale: string, key: ?string, group: ?string, change: 'added'|'modified'|'removed'}>  $stacks  each may stand on any page
     */
    public function __construct(
        /** 40 hexadecimal characters, active now. */
        public readonly string $commit,
        /** Null on the first sync. */
        public readonly ?string $previousCommit,
        public readonly array $pages,
        public readonly array $assets,
        public readonly array $stacks = [],
    ) {}
}
