<?php

declare(strict_types=1);

use Prajwal89\LaravelLogsMcp\LogFileLocator;
use Prajwal89\LaravelLogsMcp\LogReader;

require_once __DIR__ . '/../Support/temp-dir.php';

it('inherits the reader paths and files when the MCP values are null', function (): void {
    $this->dir = logsMcpTempDir();

    try {
        config([
            'laravel-logs-mcp.paths' => [$this->dir],
            'laravel-logs-mcp.files' => ['*.custom.log'],
            'laravel-logs-mcp.mcp.paths' => null,
            'laravel-logs-mcp.mcp.files' => null,
        ]);

        $this->app->forgetInstance(LogFileLocator::class);
        $this->app->forgetInstance(LogReader::class);

        logsMcpLogFile($this->dir, 'laravel.custom.log', '[2026-11-29 10:00:00] local.ERROR: custom');
        logsMcpLogFile($this->dir, 'laravel.log', '[2026-11-29 10:00:00] local.ERROR: default');

        expect(app(LogFileLocator::class)->list())->toHaveCount(1)
            ->and(app(LogFileLocator::class)->list()[0]->name)->toBe('laravel.custom.log');
    } finally {
        logsMcpRemoveDir($this->dir);
    }
});

it('lets the MCP paths narrow the reader paths', function (): void {
    $this->dir = logsMcpTempDir();
    $other = logsMcpTempDir();

    try {
        config([
            'laravel-logs-mcp.paths' => [$this->dir, $other],
            'laravel-logs-mcp.files' => ['*.log'],
            'laravel-logs-mcp.mcp.paths' => [$this->dir],
            'laravel-logs-mcp.mcp.files' => null,
        ]);

        $this->app->forgetInstance(LogFileLocator::class);
        $this->app->forgetInstance(LogReader::class);

        logsMcpLogFile($this->dir, 'laravel.log', '[2026-11-29 10:00:00] local.ERROR: visible');
        logsMcpLogFile($other, 'laravel.log', '[2026-11-29 10:00:00] local.ERROR: hidden');

        expect(app(LogFileLocator::class)->list())->toHaveCount(1);
    } finally {
        logsMcpRemoveDir($this->dir);
        logsMcpRemoveDir($other);
    }
});
