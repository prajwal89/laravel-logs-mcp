<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp;

use DateTimeImmutable;
use Exception;
use Prajwal89\LaravelLogsMcp\Exceptions\LogReaderException;
use Prajwal89\LaravelLogsMcp\Exceptions\StaleCursorException;
use Prajwal89\LaravelLogsMcp\Support\LogCursor;
use Prajwal89\LaravelLogsMcp\ValueObjects\LogEntry;
use Prajwal89\LaravelLogsMcp\ValueObjects\LogPage;

/** @internal */
final readonly class LogReader
{
    public function __construct(
        private LogFileLocator $locator,
        private LogEntryParser $parser,
        private Redactor $redactor,
        private int $pageSize = 25,
        private int $maxPageSize = 100,
        private int $maxEntryChars = 4000,
        private int $maxPageBytes = 524288,
        private int $maxScanBytes = 4194304,
        private string $defaultMinLevel = 'warning',
    ) {}

    /**
     * Read one page of entries, newest first.
     *
     * Pages are byte cursors read backwards from EOF, so page one is the
     * newest data and the cost of a page does not grow with the file size.
     *
     * @param  array{min_level?: string|null, exact_levels?: list<string>|null, since?: string|null, query?: string|null}  $filters
     */
    public function page(string $file, ?string $cursor = null, ?int $limit = null, array $filters = []): LogPage
    {
        $logFile = $this->locator->resolve($file);
        $size = (int) (filesize($logFile->path) ?: 0);
        $end = $size;

        if ($cursor !== null && $cursor !== '') {
            try {
                $end = $this->resumeOffset($logFile->path, $file, $size, $cursor);
            } catch (StaleCursorException) {
                return new LogPage(entries: [], nextCursor: null, hasMore: false, scannedBytes: 0, staleCursor: true);
            }
        }

        $limit = max(1, min($limit ?? $this->pageSize, $this->maxPageSize));
        $minRank = LogEntryParser::levelRank($this->normalizeLevel($filters['min_level'] ?? null));
        $exactRanks = $this->normalizeExactLevels($filters['exact_levels'] ?? null);
        $since = $this->parseSince($filters['since'] ?? null);
        $query = $this->normalizeQuery($filters['query'] ?? null);

        [$entries, $scanned] = $this->scan($logFile->path, $end, $limit, $minRank, $exactRanks, $since, $query);

        $selected = array_slice($entries, 0, $limit);
        $hasMore = count($entries) > count($selected);

        $returned = [];
        $redactions = 0;
        $usedBytes = 0;

        foreach ($selected as $entry) {
            $redacted = $this->redactor->redact($entry->message);
            $message = $this->ensureUtf8($redacted['text']);
            $truncated = false;
            $length = mb_strlen($message, 'UTF-8');

            if ($length > $this->maxEntryChars) {
                $removed = $length - $this->maxEntryChars;
                $message = mb_substr($message, 0, $this->maxEntryChars, 'UTF-8') . "\n...[truncated {$removed} chars]";
                $truncated = true;
            }

            $prepared = $entry->withMessage($message, $truncated);
            $encoded = (string) json_encode($prepared->toArray(), JSON_UNESCAPED_SLASHES);
            $encodedLength = strlen($encoded);

            if ($usedBytes + $encodedLength > $this->maxPageBytes && $returned !== []) {
                $hasMore = true;
                break;
            }

            $usedBytes += $encodedLength;
            $redactions += $redacted['count'];
            $returned[] = $prepared;
        }

        $nextCursor = null;

        if ($returned !== []) {
            $oldest = $returned[count($returned) - 1];
            $nextCursor = LogCursor::encode($file, $size, $oldest->offset, $oldest->headerLine);

            if ($oldest->offset > 0) {
                $hasMore = true;
            }
        }

        return new LogPage(
            entries: $returned,
            nextCursor: $nextCursor,
            hasMore: $hasMore,
            scannedBytes: $scanned,
            redactions: $redactions,
        );
    }

    /**
     * @param  array<int, true>|null  $exactRanks  Ranks to keep, or null for a minimum rank.
     * @return array{0: list<LogEntry>, 1: int}
     */
    private function scan(
        string $path,
        int $end,
        int $limit,
        int $minRank,
        ?array $exactRanks,
        ?DateTimeImmutable $since,
        ?string $query,
    ): array {
        $windowStart = $end;
        $content = '';
        $scanned = 0;
        $chunk = 65536;
        $entries = [];

        while (true) {
            $readFrom = max(0, $windowStart - $chunk);
            $length = $windowStart - $readFrom;

            if ($length <= 0) {
                break;
            }

            $content = $this->readRange($path, $readFrom, $length) . $content;
            $scanned += $length;
            $windowStart = $readFrom;

            [$entries, $stoppedAtSince] = $this->filterEntries(
                $this->parser->parse($content, $windowStart),
                $minRank,
                $exactRanks,
                $since,
                $query,
            );

            if ($stoppedAtSince || count($entries) >= $limit) {
                break;
            }

            if ($windowStart === 0 || $scanned >= $this->maxScanBytes) {
                break;
            }

            $chunk = max(1, min($chunk * 2, $this->maxScanBytes - $scanned));
        }

        return [$entries, $scanned];
    }

    /**
     * @param  list<LogEntry>  $entries  In file order.
     * @param  array<int, true>|null  $exactRanks  Ranks to keep, or null for a minimum rank.
     * @return array{0: list<LogEntry>, 1: bool} Newest first, and whether the since bound stopped the scan.
     */
    private function filterEntries(array $entries, int $minRank, ?array $exactRanks, ?DateTimeImmutable $since, ?string $query): array
    {
        $filtered = [];
        $stoppedAtSince = false;

        foreach (array_reverse($entries) as $entry) {
            if ($since instanceof DateTimeImmutable && $entry->timestamp < $since) {
                $stoppedAtSince = true;
                break;
            }

            if ($exactRanks !== null) {
                if (!isset($exactRanks[$entry->levelRank()])) {
                    continue;
                }
            } elseif ($entry->levelRank() < $minRank) {
                continue;
            }

            if ($query !== null && mb_stripos($entry->message, $query, 0, 'UTF-8') === false) {
                continue;
            }

            $filtered[] = $entry;
        }

        return [$filtered, $stoppedAtSince];
    }

    private function resumeOffset(string $path, string $file, int $size, string $cursor): int
    {
        $decoded = LogCursor::decode($cursor);

        if ($decoded['f'] !== $file) {
            throw StaleCursorException::forAnotherFile();
        }

        if ($decoded['s'] > $size) {
            throw StaleCursorException::fileShrank();
        }

        if ($decoded['o'] < 0 || $decoded['o'] > $size) {
            throw StaleCursorException::malformed();
        }

        $header = $this->readLineAt($path, $decoded['o']);

        if ($header === null || LogCursor::hash($header) !== $decoded['h']) {
            throw StaleCursorException::headerMismatch();
        }

        return $decoded['o'];
    }

    private function readRange(string $path, int $offset, int $length): string
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new LogReaderException('Unable to open the log file.');
        }

        try {
            fseek($handle, $offset);
            $contents = '';
            $remaining = $length;

            while ($remaining > 0 && !feof($handle)) {
                $chunk = fread($handle, min($remaining, 1048576));

                if ($chunk === false || $chunk === '') {
                    break;
                }

                $contents .= $chunk;
                $remaining -= strlen($chunk);
            }

            return $contents;
        } finally {
            fclose($handle);
        }
    }

    private function readLineAt(string $path, int $offset): ?string
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new LogReaderException('Unable to open the log file.');
        }

        try {
            fseek($handle, $offset);
            $line = fgets($handle, 8192);

            return $line === false ? null : rtrim($line, "\r\n");
        } finally {
            fclose($handle);
        }
    }

    private function normalizeLevel(?string $level): string
    {
        if ($level === null || $level === '') {
            return $this->defaultMinLevel;
        }

        return strtolower($level);
    }

    /**
     * Turn an exact level allowlist into a rank set.
     *
     * Null and an empty list mean "no exact filter", so the caller keeps the
     * default minimum level. When a list is present it wins over min_level;
     * the tool layer rejects sending both.
     *
     * @param  list<string>|null  $levels
     * @return array<int, true>|null
     */
    private function normalizeExactLevels(?array $levels): ?array
    {
        if ($levels === null || $levels === []) {
            return null;
        }

        $ranks = [];

        foreach ($levels as $level) {
            if ($level === '') {
                continue;
            }

            $ranks[LogEntryParser::levelRank($level)] = true;
        }

        return $ranks === [] ? null : $ranks;
    }

    private function normalizeQuery(?string $query): ?string
    {
        if ($query === null) {
            return null;
        }

        $query = trim($query);

        return $query === '' ? null : mb_substr($query, 0, 200, 'UTF-8');
    }

    private function parseSince(?string $since): ?DateTimeImmutable
    {
        if ($since === null || $since === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($since);
        } catch (Exception) {
            return null;
        }
    }

    private function ensureUtf8(string $text): string
    {
        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        return mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }
}
