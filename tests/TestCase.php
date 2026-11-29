<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Tests;

use Illuminate\Contracts\Config\Repository;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Prajwal89\LaravelLogsMcp\LaravelLogsMcpServiceProvider;

abstract class TestCase extends Orchestra
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            McpServiceProvider::class,
            LaravelLogsMcpServiceProvider::class,
        ];
    }

    /**
     * Keep every test hermetic. The web transport is off unless a test turns it
     * on, no test reads the skeleton's log directory, and the cache is in
     * memory so the rate limiter starts empty for each test.
     */
    protected function defineEnvironment($app): void
    {
        $config = $app->make(Repository::class);

        $config->set('cache.default', 'array');

        $config->set('laravel-logs-mcp.paths', []);
        $config->set('laravel-logs-mcp.files', ['*.log']);

        $config->set('laravel-logs-mcp.mcp.paths', []);
        $config->set('laravel-logs-mcp.mcp.files', ['*.log']);
        $config->set('laravel-logs-mcp.mcp.web_enabled', false);
        $config->set('laravel-logs-mcp.mcp.key_hashes', []);
    }
}
