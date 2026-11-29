<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\ValueObjects;

use DateTimeImmutable;
use DateTimeInterface;
use Prajwal89\LaravelLogsMcp\LogEntryParser;

/** @internal */
final readonly class LogEntry
{
    public function __construct(
        public DateTimeImmutable $timestamp,
        public string $channel,
        public string $level,
        public string $message,
        public int $offset,
        public string $headerLine,
        public bool $truncated = false,
    ) {}

    /**
     * @return array{timestamp: string, channel: string, level: string, message: string, offset: int, truncated: bool}
     */
    public function toArray(): array
    {
        return [
            'timestamp' => $this->timestamp->format(DateTimeInterface::ATOM),
            'channel' => $this->channel,
            'level' => $this->level,
            'message' => $this->message,
            'offset' => $this->offset,
            'truncated' => $this->truncated,
        ];
    }

    public function levelRank(): int
    {
        return LogEntryParser::levelRank($this->level);
    }

    public function withMessage(string $message, bool $truncated): self
    {
        return new self(
            timestamp: $this->timestamp,
            channel: $this->channel,
            level: $this->level,
            message: $message,
            offset: $this->offset,
            headerLine: $this->headerLine,
            truncated: $truncated,
        );
    }
}
