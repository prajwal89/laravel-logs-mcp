<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\ValueObjects;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/** @internal */
final readonly class LogFile
{
    public function __construct(
        public string $name,
        public string $path,
        public int $bytes,
        public DateTimeImmutable $modifiedAt,
        public bool $isCurrent,
    ) {}

    /**
     * The absolute path is internal and is never serialized.
     *
     * @return array{name: string, bytes: int, modified_at: string, modified_human: string, is_current: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'bytes' => $this->bytes,
            'modified_at' => $this->modifiedAt->format(DateTimeInterface::ATOM),
            'modified_human' => Carbon::instance($this->modifiedAt)->diffForHumans(),
            'is_current' => $this->isCurrent,
        ];
    }
}
