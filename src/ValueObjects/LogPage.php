<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\ValueObjects;

/** @internal */
final readonly class LogPage
{
    /**
     * @param  list<LogEntry>  $entries  Newest first.
     */
    public function __construct(
        public array $entries,
        public ?string $nextCursor,
        public bool $hasMore,
        public int $scannedBytes,
        public int $redactions = 0,
        public bool $staleCursor = false,
    ) {}
}
