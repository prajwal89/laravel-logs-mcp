<?php

declare(strict_types=1);
use Prajwal89\LaravelLogsMcp\LogEntryParser;
use Prajwal89\LaravelLogsMcp\LogFileLocator;
use Prajwal89\LaravelLogsMcp\LogReader;
use Prajwal89\LaravelLogsMcp\Redactor;

if (!function_exists('logsMcpTempDir')) {
    function logsMcpTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/laravel-logs-mcp-' . bin2hex(random_bytes(8));

        mkdir($dir, 0777, true);

        return $dir;
    }
}

if (!function_exists('logsMcpRemoveDir')) {
    function logsMcpRemoveDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $entry;

            if (is_link($path) || is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                logsMcpRemoveDir($path);
            }
        }

        rmdir($dir);
    }
}

if (!function_exists('logsMcpLogFile')) {
    function logsMcpLogFile(string $dir, string $name, string $content): string
    {
        $path = $dir . DIRECTORY_SEPARATOR . $name;

        file_put_contents($path, $content);

        return $path;
    }
}

if (!function_exists('logsMcpReader')) {
    /**
     * @param  array<string, mixed>  $options
     */
    function logsMcpReader(string $dir, array $options = []): LogReader
    {
        return new LogReader(
            locator: new LogFileLocator(
                paths: [$dir],
                patterns: $options['files'] ?? ['*.log'],
                now: $options['now'] ?? null,
            ),
            parser: new LogEntryParser,
            redactor: new Redactor($options['redaction'] ?? []),
            pageSize: $options['page_size'] ?? 25,
            maxPageSize: $options['max_page_size'] ?? 100,
            maxEntryChars: $options['max_entry_chars'] ?? 4000,
            maxPageBytes: $options['max_page_bytes'] ?? 524288,
            maxScanBytes: $options['max_scan_bytes'] ?? 4194304,
            defaultMinLevel: $options['default_min_level'] ?? 'warning',
        );
    }
}
