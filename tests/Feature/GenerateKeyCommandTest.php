<?php

declare(strict_types=1);

it('prints the new environment names and the configured route', function (): void {
    config(['laravel-logs-mcp.mcp.route' => '/logs/mcp']);

    $this->artisan('laravel-logs-mcp:key')
        ->expectsOutputToContain('LARAVEL_LOGS_MCP_KEY_HASHES=')
        ->expectsOutputToContain('LARAVEL_LOGS_MCP_ENABLED=true')
        ->expectsOutputToContain('POST /logs/mcp')
        ->assertSuccessful();
});
