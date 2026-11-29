<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();
    $this->content = implode("\n", [
        '[2026-11-29 10:00:00] local.ERROR: entry-1',
        '[2026-11-29 10:01:00] local.ERROR: entry-2',
        '[2026-11-29 10:02:00] local.ERROR: entry-3',
        '[2026-11-29 10:03:00] local.ERROR: entry-4',
        '[2026-11-29 10:04:00] local.ERROR: entry-5',
    ]) . "\n";

    logsMcpLogFile($this->dir, 'laravel.log', $this->content);
    $this->reader = logsMcpReader($this->dir);
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

it('returns the newest entries on page one', function (): void {
    $page = $this->reader->page('laravel.log', null, 2);

    expect($page->entries)->toHaveCount(2)
        ->and($page->entries[0]->message)->toContain('entry-5')
        ->and($page->entries[1]->message)->toContain('entry-4')
        ->and($page->hasMore)->toBeTrue()
        ->and($page->nextCursor)->toBeString();
});

it('returns disjoint entries on two consecutive pages', function (): void {
    $first = $this->reader->page('laravel.log', null, 2);
    $second = $this->reader->page('laravel.log', $first->nextCursor, 2);

    $firstOffsets = array_map(fn ($entry): int => $entry->offset, $first->entries);
    $secondOffsets = array_map(fn ($entry): int => $entry->offset, $second->entries);

    expect(array_intersect($firstOffsets, $secondOffsets))->toBe([])
        ->and($second->entries[0]->message)->toContain('entry-3')
        ->and($second->entries[1]->message)->toContain('entry-2');
});

it('marks the final page as having no more entries', function (): void {
    $first = $this->reader->page('laravel.log', null, 2);
    $second = $this->reader->page('laravel.log', $first->nextCursor, 2);
    $third = $this->reader->page('laravel.log', $second->nextCursor, 2);

    expect($third->entries)->toHaveCount(1)
        ->and($third->entries[0]->message)->toContain('entry-1')
        ->and($third->hasMore)->toBeFalse()
        ->and($third->nextCursor)->toBeString();
});

it('keeps a cursor valid when the file grows', function (): void {
    $first = $this->reader->page('laravel.log', null, 2);

    logsMcpLogFile(
        $this->dir,
        'laravel.log',
        $this->content . "[2026-11-29 10:05:00] local.ERROR: entry-6\n",
    );

    $second = $this->reader->page('laravel.log', $first->nextCursor, 2);

    expect($second->staleCursor)->toBeFalse()
        ->and($second->entries[0]->message)->toContain('entry-3')
        ->and($second->entries[1]->message)->toContain('entry-2');
});

it('reads one large entry that spans more than one block', function (): void {
    $body = str_repeat('stack line' . "\n", 12000);
    logsMcpLogFile($this->dir, 'big.log', '[2026-11-29 10:00:00] local.ERROR: huge' . "\n" . $body . 'end');

    $reader = logsMcpReader($this->dir, ['max_scan_bytes' => 2097152]);
    $page = $reader->page('big.log', null, 1);

    expect($page->entries)->toHaveCount(1)
        ->and($page->entries[0]->message)->toContain('stack line');
});

it('clamps the limit to the configured page size', function (): void {
    $reader = logsMcpReader($this->dir, ['max_page_size' => 3]);

    expect($reader->page('laravel.log', null, 50)->entries)->toHaveCount(3);
});

it('applies a byte budget while encoding the page', function (): void {
    $reader = logsMcpReader($this->dir, ['max_page_bytes' => 300]);
    $page = $reader->page('laravel.log', null, 5);

    expect(count($page->entries))->toBeLessThan(5)
        ->and($page->hasMore)->toBeTrue();
});
