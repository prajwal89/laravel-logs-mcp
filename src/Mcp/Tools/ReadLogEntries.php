<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Prajwal89\LaravelLogsMcp\Exceptions\LogFileNotAllowedException;
use Prajwal89\LaravelLogsMcp\LogEntryParser;
use Prajwal89\LaravelLogsMcp\LogReader;
use Prajwal89\LaravelLogsMcp\ValueObjects\LogEntry;

#[Name('read_log_entries')]
#[Description('Read log entries newest first, in bounded, redacted pages. Call without a cursor for the newest page, then pass the returned next_cursor to page backwards. Entries are split on log entry boundaries, so a stack trace stays attached to its header.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ReadLogEntries extends Tool
{
    public function __construct(private readonly LogReader $reader) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'file' => $schema
                ->string()
                ->max(255)
                ->required()
                ->description('A file name returned by list_log_files, for example laravel-2026-11-29.log.'),
            'cursor' => $schema
                ->string()
                ->max(512)
                ->description('The next_cursor from the previous page. Omit it for the newest entries.'),
            'limit' => $schema
                ->integer()
                ->min(1)
                ->max(100)
                ->default(25)
                ->description('Entries per page. Clamped to the configured maximum.'),
            'min_level' => $schema
                ->string()
                ->enum(array_keys(LogEntryParser::LEVELS))
                ->description('Lowest level to return. Defaults to warning.'),
            'since' => $schema
                ->string()
                ->max(40)
                ->description('Only entries at or after this date, for example 2026-11-29T00:00:00Z.'),
            'query' => $schema
                ->string()
                ->max(200)
                ->description('Case-insensitive substring match over the entry text. Not a regular expression.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'max:255'],
            'cursor' => ['nullable', 'string', 'max:512'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'min_level' => ['nullable', 'string', 'in:' . implode(',', array_keys(LogEntryParser::LEVELS))],
            'since' => ['nullable', 'date'],
            'query' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $page = $this->reader->page(
                file: (string) $validated['file'],
                cursor: isset($validated['cursor']) ? (string) $validated['cursor'] : null,
                limit: isset($validated['limit']) ? (int) $validated['limit'] : null,
                filters: [
                    'min_level' => isset($validated['min_level']) ? (string) $validated['min_level'] : null,
                    'since' => isset($validated['since']) ? (string) $validated['since'] : null,
                    'query' => isset($validated['query']) ? (string) $validated['query'] : null,
                ],
            );
        } catch (LogFileNotAllowedException) {
            return Response::structured(['error' => 'unknown_file']);
        }

        if ($page->staleCursor) {
            return Response::structured([
                'error' => 'stale_cursor',
                'hint' => 'retry without a cursor',
            ]);
        }

        return Response::structured([
            'entries' => array_map(static fn (LogEntry $entry): array => $entry->toArray(), $page->entries),
            'next_cursor' => $page->nextCursor,
            'has_more' => $page->hasMore,
            'scanned_bytes' => $page->scannedBytes,
            'redactions' => $page->redactions,
        ]);
    }
}
