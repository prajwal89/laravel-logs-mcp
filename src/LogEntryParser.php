<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Prajwal89\LaravelLogsMcp\ValueObjects\LogEntry;

/** @internal */
final class LogEntryParser
{
    /**
     * Monolog header: [2026-11-29 12:00:00] channel.LEVEL: message.
     */
    public const HEADER_PATTERN = '/^\[(?<ts>\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?)\]\s+(?<channel>[A-Za-z0-9_.-]+)\.(?<level>[A-Z]+):\s?(?<message>.*)$/';

    /**
     * Ordered levels. An unknown level sorts below debug (rank -1) and is
     * returned as written.
     *
     * @var array<string, int>
     */
    public const LEVELS = [
        'debug' => 0,
        'info' => 1,
        'notice' => 2,
        'warning' => 3,
        'error' => 4,
        'critical' => 5,
        'alert' => 6,
        'emergency' => 7,
    ];

    public static function levelRank(string $level): int
    {
        return self::LEVELS[strtolower($level)] ?? -1;
    }

    /**
     * Parse a block of log content into entries, in file order.
     *
     * Lines before the first header are ignored. Every line until the next
     * header belongs to the entry above it, so a stack trace stays attached.
     *
     * @return list<LogEntry>
     */
    public function parse(string $content, int $startOffset = 0): array
    {
        if ($content === '') {
            return [];
        }

        $lines = [];
        $offsets = [];
        $position = 0;

        foreach (explode("\n", $content) as $line) {
            $lines[] = rtrim($line, "\r");
            $offsets[] = $position;
            $position += strlen($line) + 1;
        }

        $headerIndexes = [];

        foreach ($lines as $index => $line) {
            if (preg_match(self::HEADER_PATTERN, $line) === 1) {
                $headerIndexes[] = $index;
            }
        }

        $entries = [];

        foreach ($headerIndexes as $position => $headerIndex) {
            $endIndex = $headerIndexes[$position + 1] ?? count($lines);
            $raw = implode("\n", array_slice($lines, $headerIndex, $endIndex - $headerIndex));
            $raw = rtrim($raw, "\n");

            if (preg_match(self::HEADER_PATTERN, $lines[$headerIndex], $matches) !== 1) {
                continue;
            }

            try {
                $timestamp = new DateTimeImmutable($matches['ts'], new DateTimeZone(date_default_timezone_get()));
            } catch (Exception) {
                continue;
            }

            $entries[] = new LogEntry(
                timestamp: $timestamp,
                channel: $matches['channel'],
                level: strtolower($matches['level']),
                message: $raw,
                offset: $startOffset + $offsets[$headerIndex],
                headerLine: $lines[$headerIndex],
            );
        }

        return $entries;
    }
}
