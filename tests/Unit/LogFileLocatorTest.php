<?php

declare(strict_types=1);

use Prajwal89\LaravelLogsMcp\LogFileLocator;
use Prajwal89\LaravelLogsMcp\ValueObjects\LogFile;

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

it('lists log files newest first', function (): void {
    touch($this->dir . '/laravel-2026-11-27.log', 1_700_000_000);
    touch($this->dir . '/laravel-2026-11-29.log', 1_700_200_000);
    touch($this->dir . '/laravel-2026-11-28.log', 1_700_100_000);

    $files = (new LogFileLocator([$this->dir]))->list();

    expect(array_map(fn (LogFile $file): string => $file->name, $files))->toBe([
        'laravel-2026-11-29.log',
        'laravel-2026-11-28.log',
        'laravel-2026-11-27.log',
    ]);
});

it('marks a file modified today as current', function (): void {
    $now = new DateTimeImmutable('2026-11-29 12:00:00');

    touch($this->dir . '/today.log', $now->setTime(9, 0)->getTimestamp());
    touch($this->dir . '/yesterday.log', $now->modify('-1 day')->setTime(23, 0)->getTimestamp());

    $files = (new LogFileLocator([$this->dir], ['*.log'], $now))->list();

    $byName = [];

    foreach ($files as $file) {
        $byName[$file->name] = $file;
    }

    expect($byName['today.log']->isCurrent)->toBeTrue()
        ->and($byName['yesterday.log']->isCurrent)->toBeFalse();
});

it('returns an empty list when a directory has no log files', function (): void {
    file_put_contents($this->dir . '/notes.txt', 'not a log');

    expect((new LogFileLocator([$this->dir]))->list())->toBe([]);
});

it('deduplicates a file reachable through two configured directories', function (): void {
    file_put_contents($this->dir . '/laravel.log', 'test');

    $files = (new LogFileLocator([$this->dir, $this->dir]))->list();

    expect($files)->toHaveCount(1);
});

it('never serializes the absolute path', function (): void {
    file_put_contents($this->dir . '/laravel.log', 'test');

    $array = (new LogFileLocator([$this->dir]))->list()[0]->toArray();

    expect($array)->toHaveKeys(['name', 'bytes', 'modified_at', 'modified_human', 'is_current'])
        ->and($array)->not->toHaveKey('path')
        ->and(json_encode($array))->not->toContain($this->dir);
});

it('ignores files that the path guard rejects', function (): void {
    file_put_contents($this->dir . '/laravel.log', 'test');
    symlink('/etc/passwd', $this->dir . '/linked.log');

    $names = array_map(fn (LogFile $file): string => $file->name, (new LogFileLocator([$this->dir]))->list());

    expect($names)->toBe(['laravel.log']);
});
