<?php

namespace NeraStatic\LaravelContent\Export;

/**
 * What an export did.
 *
 * @internal
 */
final class Result
{
    /**
     * @param  int  $routes  the marked routes
     * @param  list<string>  $written  the addresses that are files now
     * @param  array<string, string>  $failed  address => why it is no file
     * @param  list<string>  $errors  marks that name no addresses, each with its route
     */
    public function __construct(
        public readonly int $routes = 0,
        public readonly array $written = [],
        public readonly array $failed = [],
        public readonly array $errors = [],
    ) {}

    public function complete(): bool
    {
        return $this->failed === [] && $this->errors === [];
    }
}
