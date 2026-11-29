<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Prajwal89\LaravelLogsMcp\Console\Commands\GenerateKeyCommand;
use Prajwal89\LaravelLogsMcp\Support\McpTransport;

class LaravelLogsMcpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/laravel-logs-mcp.php', 'laravel-logs-mcp');

        $this->app->singleton(LogFileLocator::class, fn (): LogFileLocator => new LogFileLocator(
            paths: $this->configuredPaths(),
            patterns: $this->configuredFiles(),
        ));

        $this->app->singleton(LogReader::class, function (Application $app): LogReader {
            $config = (array) config('laravel-logs-mcp', []);

            return new LogReader(
                locator: $app->make(LogFileLocator::class),
                parser: new LogEntryParser,
                redactor: new Redactor((array) ($config['redaction'] ?? [])),
                pageSize: (int) ($config['page_size'] ?? 25),
                maxPageSize: (int) ($config['max_page_size'] ?? 100),
                maxEntryChars: (int) ($config['max_entry_chars'] ?? 4000),
                maxPageBytes: (int) ($config['max_page_bytes'] ?? 524288),
                maxScanBytes: (int) ($config['max_scan_bytes'] ?? 4194304),
                defaultMinLevel: (string) ($config['default_min_level'] ?? 'warning'),
            );
        });
    }

    public function boot(): void
    {
        // The package registers no route on install. routes/ai.php is loaded only
        // when a transport is enabled and laravel/mcp is installed, so a plain
        // install exposes nothing.
        $this->publishes([
            __DIR__ . '/../config/laravel-logs-mcp.php' => config_path('laravel-logs-mcp.php'),
        ], 'laravel-logs-mcp');

        if ($this->app->runningInConsole()) {
            // Key generation must not require laravel/mcp.
            $this->commands([GenerateKeyCommand::class]);
        }

        $mcp = (array) config('laravel-logs-mcp.mcp', []);

        if (!McpTransport::enabled($mcp)) {
            return;
        }

        $limiter = (string) ($mcp['rate_limiter'] ?? 'laravel-logs-mcp');

        RateLimiter::for(
            $limiter,
            static fn (Request $request): Limit => Limit::perMinute((int) config('laravel-logs-mcp.mcp.rate_limit', 30))->by($request->ip()),
        );

        $this->loadRoutesFrom(__DIR__ . '/../routes/ai.php');
    }

    /**
     * The MCP block may expose a narrower file set than the reader, and the
     * server must use that narrower value wherever it differs.
     *
     * @return list<string>
     */
    private function configuredPaths(): array
    {
        $mcp = (array) config('laravel-logs-mcp.mcp', []);
        $paths = $mcp['paths'] ?? config('laravel-logs-mcp.paths', []);

        return array_values(array_filter((array) $paths, is_string(...)));
    }

    /**
     * @return list<string>
     */
    private function configuredFiles(): array
    {
        $mcp = (array) config('laravel-logs-mcp.mcp', []);
        $files = $mcp['files'] ?? config('laravel-logs-mcp.files', ['*.log']);

        return array_values(array_filter((array) $files, is_string(...)));
    }
}
