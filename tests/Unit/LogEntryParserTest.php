<?php

declare(strict_types=1);

use Prajwal89\LaravelLogsMcp\LogEntryParser;

require_once __DIR__ . '/../Support/temp-dir.php';

it('parses a single line entry', function (): void {
    $entries = (new LogEntryParser)->parse('[2026-11-29 10:00:00] local.ERROR: Something failed');

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->level)->toBe('error')
        ->and($entries[0]->channel)->toBe('local')
        ->and($entries[0]->message)->toBe('[2026-11-29 10:00:00] local.ERROR: Something failed')
        ->and($entries[0]->timestamp->format('Y-m-d H:i:s'))->toBe('2026-11-29 10:00:00');
});

it('keeps a forty line stack trace as one entry', function (): void {
    $lines = ['[2026-11-29 10:00:00] production.ERROR: Boom'];

    for ($i = 1; $i <= 40; $i++) {
        $lines[] = "#{$i} /var/www/app/file{$i}.php({$i}): call()";
    }

    $entries = (new LogEntryParser)->parse(implode("\n", $lines));

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->message)->toContain('#40 /var/www/app/file40.php');
});

it('splits two entries with no blank line between them', function (): void {
    $content = "[2026-11-29 10:00:00] local.ERROR: First\n[2026-11-29 10:01:00] local.INFO: Second";

    $entries = (new LogEntryParser)->parse($content);

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->level)->toBe('error')
        ->and($entries[1]->level)->toBe('info')
        ->and($entries[1]->offset)->toBe(strlen('[2026-11-29 10:00:00] local.ERROR: First') + 1);
});

it('ignores content before the first header', function (): void {
    $content = "9:00:00] local.ERROR: partial line\n[2026-11-29 10:00:00] local.ERROR: Real entry";

    $entries = (new LogEntryParser)->parse($content);

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->message)->not->toContain('partial line');
});

it('returns the final entry when the file has no trailing newline', function (): void {
    $entries = (new LogEntryParser)->parse('[2026-11-29 10:00:00] local.ERROR: Last line');

    expect($entries)->toHaveCount(1)
        ->and($entries[0]->message)->toEndWith('Last line');
});

it('parses fractional seconds', function (): void {
    $entries = (new LogEntryParser)->parse('[2026-11-29 10:00:00.123456] local.INFO: With micros');

    expect($entries[0]->timestamp->format('Y-m-d H:i:s.u'))->toBe('2026-11-29 10:00:00.123456');
});

it('returns an unknown level as written and ranks it below debug', function (): void {
    $entries = (new LogEntryParser)->parse('[2026-11-29 10:00:00] local.TRACE: Custom level');

    expect($entries[0]->level)->toBe('trace')
        ->and($entries[0]->levelRank())->toBe(-1)
        ->and(LogEntryParser::levelRank('debug'))->toBe(0)
        ->and(LogEntryParser::levelRank('emergency'))->toBe(7);
});

it('handles Windows line endings', function (): void {
    $content = "[2026-11-29 10:00:00] local.ERROR: Windows\r\ncontinuation\r\n[2026-11-29 10:01:00] local.INFO: Next\r\n";

    $entries = (new LogEntryParser)->parse($content);

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->message)->toContain('continuation')
        ->and($entries[0]->message)->not->toContain("\r");
});
