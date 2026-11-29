<?php

declare(strict_types=1);

use Prajwal89\LaravelLogsMcp\Support\LogCursor;

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();
    $this->content = implode("\n", [
        '[2026-11-29 10:00:00] local.ERROR: entry-1',
        '[2026-11-29 10:01:00] local.ERROR: entry-2',
        '[2026-11-29 10:02:00] local.ERROR: entry-3',
    ]) . "\n";

    logsMcpLogFile($this->dir, 'laravel.log', $this->content);
    $this->reader = logsMcpReader($this->dir);
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

it('reports a stale cursor when the file was truncated', function (): void {
    $page = $this->reader->page('laravel.log', null, 1);

    logsMcpLogFile($this->dir, 'laravel.log', '[2026-11-29 10:00:00] local.ERROR: tiny');

    $stale = $this->reader->page('laravel.log', $page->nextCursor, 1);

    expect($stale->staleCursor)->toBeTrue()
        ->and($stale->entries)->toBe([]);
});

it('reports a stale cursor when the file was rotated', function (): void {
    $page = $this->reader->page('laravel.log', null, 1);

    unlink($this->dir . '/laravel.log');
    logsMcpLogFile($this->dir, 'laravel.log', '');

    expect($this->reader->page('laravel.log', $page->nextCursor, 1)->staleCursor)->toBeTrue();
});

it('reports a stale cursor that belongs to another file', function (): void {
    $cursor = LogCursor::encode('other.log', strlen($this->content), 0, '[2026-11-29 10:00:00] local.ERROR: entry-1');

    expect($this->reader->page('laravel.log', $cursor, 1)->staleCursor)->toBeTrue();
});

it('reports a stale cursor when the header crc32 does not match', function (): void {
    $cursor = LogCursor::encode('laravel.log', strlen($this->content), 0, '[2026-11-29 10:00:00] local.ERROR: rewritten');

    expect($this->reader->page('laravel.log', $cursor, 1)->staleCursor)->toBeTrue();
});

it('reports a stale cursor with an unsupported version', function (): void {
    $payload = (string) json_encode(['v' => 99, 'f' => 'laravel.log', 's' => strlen($this->content), 'o' => 0, 'h' => '00000000']);
    $cursor = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');

    expect($this->reader->page('laravel.log', $cursor, 1)->staleCursor)->toBeTrue();
});

it('reports a stale cursor that is not decodable', function (): void {
    expect($this->reader->page('laravel.log', 'not-a-cursor', 1)->staleCursor)->toBeTrue();
});
