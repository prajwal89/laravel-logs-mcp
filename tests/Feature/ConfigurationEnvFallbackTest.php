<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/config-env.php';

it('prefers the current env name over both earlier names', function (): void {
    $config = logsMcpConfigWithEnv([
        'LARAVEL_LOGS_MCP_ENABLED' => 'true',
        'LOG_READER_MCP_ENABLED' => 'false',
        'LOG_MCP_ENABLED' => 'false',
        'LARAVEL_LOGS_MCP_RATE_LIMIT' => '11',
        'LOG_READER_MCP_RATE_LIMIT' => '22',
        'LOG_MCP_RATE_LIMIT' => '33',
    ]);

    expect($config['mcp']['web_enabled'])->toBeTrue()
        ->and($config['mcp']['rate_limit'])->toBe(11);
});

it('reads the LOG_READER_MCP_* names when the current name is unset', function (): void {
    $config = logsMcpConfigWithEnv([
        'LARAVEL_LOGS_MCP_ENABLED' => null,
        'LOG_READER_MCP_ENABLED' => 'true',
        'LOG_MCP_ENABLED' => 'false',
        'LARAVEL_LOGS_MCP_ROUTE' => null,
        'LOG_READER_MCP_ROUTE' => '/mcp/reader',
        'LOG_MCP_ROUTE' => '/mcp/legacy',
    ]);

    expect($config['mcp']['web_enabled'])->toBeTrue()
        ->and($config['mcp']['route'])->toBe('/mcp/reader');
});

it('reads the original LOG_MCP_* names when both later names are unset', function (): void {
    $config = logsMcpConfigWithEnv([
        'LARAVEL_LOGS_MCP_ENABLED' => null,
        'LOG_READER_MCP_ENABLED' => null,
        'LOG_MCP_ENABLED' => 'true',
        'LARAVEL_LOGS_MCP_KEY_HASHES' => null,
        'LOG_READER_MCP_KEY_HASHES' => null,
        'LOG_MCP_KEY_HASHES' => 'abc123, def456',
    ]);

    expect($config['mcp']['web_enabled'])->toBeTrue()
        ->and($config['mcp']['key_hashes'])->toBe(['abc123', 'def456']);
});

it('keeps the web transport off when no name is set', function (): void {
    $config = logsMcpConfigWithEnv([
        'LARAVEL_LOGS_MCP_ENABLED' => null,
        'LOG_READER_MCP_ENABLED' => null,
        'LOG_MCP_ENABLED' => null,
    ]);

    expect($config['mcp']['web_enabled'])->toBeFalse()
        ->and($config['mcp']['local_enabled'])->toBeTrue();
});
