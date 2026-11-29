<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

it('returns a bounded page from a five megabyte file without scanning the whole file', function (): void {
    $path = $this->dir . '/large.log';
    $handle = fopen($path, 'wb');

    for ($i = 1; $i <= 20000; $i++) {
        fwrite($handle, sprintf(
            "[2026-11-29 10:%02d:%02d] production.ERROR: Entry %05d %s\n",
            intdiv($i, 60) % 60,
            $i % 60,
            $i,
            str_repeat('payload-', 20),
        ));
    }

    fclose($handle);

    $bytes = (int) filesize($path);
    $reader = logsMcpReader($this->dir);
    $page = $reader->page('large.log', null, 25);

    expect($bytes)->toBeGreaterThan(4194304)
        ->and($page->entries)->toHaveCount(25)
        ->and($page->entries[0]->message)->toContain('Entry 20000')
        ->and($page->scannedBytes)->toBeLessThan(524288)
        ->and($page->hasMore)->toBeTrue();
});
