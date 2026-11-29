<?php

declare(strict_types=1);

use Prajwal89\LaravelLogsMcp\Exceptions\LogFileNotAllowedException;
use Prajwal89\LaravelLogsMcp\Support\PathGuard;

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();
    $this->guard = new PathGuard;
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

it('resolves a log file inside the base directory', function (): void {
    file_put_contents($this->dir . '/laravel-2026-11-29.log', 'test');

    $resolved = $this->guard->resolve('laravel-2026-11-29.log', [$this->dir]);

    expect($resolved)->toBe(realpath($this->dir . '/laravel-2026-11-29.log'));
});

it('rejects a parent directory traversal', function (): void {
    expect(fn (): string => $this->guard->resolve('../../.env', [$this->dir]))
        ->toThrow(LogFileNotAllowedException::class);
});

it('rejects a name containing a subdirectory', function (): void {
    expect(fn (): string => $this->guard->resolve('sub/dir/laravel.log', [$this->dir]))
        ->toThrow(LogFileNotAllowedException::class);
});

it('rejects an absolute path', function (): void {
    expect(fn (): string => $this->guard->resolve('/etc/passwd', [$this->dir]))
        ->toThrow(LogFileNotAllowedException::class);
});

it('rejects a dotfile', function (): void {
    file_put_contents($this->dir . '/.hidden.log', 'test');

    expect(fn (): string => $this->guard->resolve('.hidden.log', [$this->dir]))
        ->toThrow(LogFileNotAllowedException::class);
});

it('rejects a symlink that points outside the base directory', function (): void {
    symlink('/etc/passwd', $this->dir . '/linked.log');

    expect(fn (): string => $this->guard->resolve('linked.log', [$this->dir]))
        ->toThrow(LogFileNotAllowedException::class);
});

it('rejects a missing file', function (): void {
    expect(fn (): string => $this->guard->resolve('missing.log', [$this->dir]))
        ->toThrow(LogFileNotAllowedException::class);
});

it('rejects a non log extension', function (): void {
    file_put_contents($this->dir . '/laravel.txt', 'test');

    expect(fn (): string => $this->guard->resolve('laravel.txt', [$this->dir]))
        ->toThrow(LogFileNotAllowedException::class);
});

it('rejects a name that escapes through a subdirectory base', function (): void {
    mkdir($this->dir . '/logs');
    file_put_contents($this->dir . '/secret.log', 'test');

    expect(fn (): string => $this->guard->resolve('../secret.log', [$this->dir . '/logs']))
        ->toThrow(LogFileNotAllowedException::class);
});

it('does not echo a server path in the exception message', function (): void {
    try {
        $this->guard->resolve('missing.log', [$this->dir]);
        $this->fail('Expected the guard to reject the file.');
    } catch (LogFileNotAllowedException $logFileNotAllowedException) {
        expect($logFileNotAllowedException->getMessage())->not->toContain($this->dir);
    }
});
