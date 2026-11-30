<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();

    logsMcpLogFile($this->dir, 'laravel.log', implode("\n", [
        '[2026-11-29 10:00:00] local.DEBUG: debug entry',
        '[2026-11-29 10:01:00] local.INFO: info entry',
        '[2026-11-29 10:02:00] local.WARNING: warning entry',
        '[2026-11-29 10:03:00] local.ERROR: error entry',
        '[2026-11-29 10:04:00] local.ERROR: Polar webhook received',
        '[2026-11-29 10:05:00] local.ERROR: unrelated failure',
    ]) . "\n");

    $this->reader = logsMcpReader($this->dir);
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

it('defaults the minimum level to warning', function (): void {
    $messages = array_map(fn ($entry): string => $entry->message, $this->reader->page('laravel.log', null, 10)->entries);

    expect($messages)->toHaveCount(4)
        ->and(implode("\n", $messages))->not->toContain('debug entry')
        ->and(implode("\n", $messages))->not->toContain('info entry');
});

it('lowers the minimum level when asked', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['min_level' => 'debug']);

    expect($page->entries)->toHaveCount(6);
});

it('raises the minimum level when asked', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['min_level' => 'error']);

    expect($page->entries)->toHaveCount(3);
});

it('returns only the exact levels when asked', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['exact_levels' => ['error']]);

    expect($page->entries)->toHaveCount(3)
        ->and(implode("\n", array_map(fn ($entry): string => $entry->message, $page->entries)))
        ->not->toContain('warning entry');
});

it('returns a non contiguous set of exact levels', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['exact_levels' => ['debug', 'warning']]);

    expect($page->entries)->toHaveCount(2)
        ->and(implode("\n", array_map(fn ($entry): string => $entry->message, $page->entries)))
        ->toContain('debug entry')
        ->toContain('warning entry')
        ->not->toContain('info entry');
});

it('falls back to the default level when exact levels is empty', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['exact_levels' => []]);

    expect($page->entries)->toHaveCount(4);
});

it('prefers exact levels over a minimum level', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, [
        'min_level' => 'debug',
        'exact_levels' => ['error'],
    ]);

    expect($page->entries)->toHaveCount(3);
});

it('filters by a since bound', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['since' => '2026-11-29T10:03:00']);

    expect($page->entries)->toHaveCount(3)
        ->and($page->entries[0]->message)->toContain('unrelated failure');
});

it('filters by a case insensitive substring query', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['query' => 'POLAR']);

    expect($page->entries)->toHaveCount(1)
        ->and($page->entries[0]->message)->toContain('Polar webhook');
});

it('keeps a query with no match empty', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['query' => 'no-such-text']);

    expect($page->entries)->toBe([])
        ->and($page->hasMore)->toBeFalse();
});

it('caps a query at two hundred characters', function (): void {
    $page = $this->reader->page('laravel.log', null, 10, ['query' => str_repeat('a', 500)]);

    expect($page->entries)->toBe([]);
});
