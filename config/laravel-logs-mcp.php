<?php

declare(strict_types=1);

return [
    /*
     * Directories searched for log files. Defaults to the host application's
     * log directory, so no package default names an application-specific path.
     */
    'paths' => [storage_path('logs')],

    'files' => ['*.log'],

    'page_size' => 25,
    'max_page_size' => 100,
    'max_entry_chars' => 4000,
    'max_page_bytes' => 524288,
    'max_scan_bytes' => 4194304,

    'default_min_level' => env('LARAVEL_LOGS_MCP_DEFAULT_LEVEL', env('LOG_READER_DEFAULT_LEVEL', 'warning')),

    'redaction' => [
        'emails' => true,
        'bearer_tokens' => true,
        'key_prefixes' => true,
        'credential_pairs' => true,
        'public_ip_addresses' => true,
    ],

    /*
     * The MCP server. The web transport is off by default, so an install adds
     * no route. The local transport defaults on because stdio has no network
     * socket; it only registers a handle that `mcp:start` can use.
     *
     * LARAVEL_LOGS_MCP_* is the current name. LOG_READER_MCP_* and LOG_MCP_*
     * are earlier names, read as fallbacks so an existing deployment keeps
     * working. The current name wins when more than one is set.
     */
    'mcp' => [
        'local_enabled' => env(
            'LARAVEL_LOGS_MCP_LOCAL',
            env('LOG_READER_MCP_LOCAL', env('LOG_MCP_LOCAL', true)),
        ),
        'web_enabled' => env(
            'LARAVEL_LOGS_MCP_ENABLED',
            env('LOG_READER_MCP_ENABLED', env('LOG_MCP_ENABLED', false)),
        ),
        'server_name' => env(
            'LARAVEL_LOGS_MCP_SERVER_NAME',
            env('LOG_READER_MCP_SERVER_NAME', env('LOG_MCP_SERVER_NAME', 'logs')),
        ),
        'display_name' => env(
            'LARAVEL_LOGS_MCP_DISPLAY_NAME',
            env(
                'LOG_READER_MCP_DISPLAY_NAME',
                env('LOG_MCP_DISPLAY_NAME', config('app.name', 'Application') . ' Logs'),
            ),
        ),
        'key_hashes' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env(
                'LARAVEL_LOGS_MCP_KEY_HASHES',
                env('LOG_READER_MCP_KEY_HASHES', env('LOG_MCP_KEY_HASHES', '')),
            )),
        ))),
        'rate_limit' => (int) env(
            'LARAVEL_LOGS_MCP_RATE_LIMIT',
            env('LOG_READER_MCP_RATE_LIMIT', env('LOG_MCP_RATE_LIMIT', 30)),
        ),
        'rate_limiter' => 'laravel-logs-mcp',
        'route' => env(
            'LARAVEL_LOGS_MCP_ROUTE',
            env('LOG_READER_MCP_ROUTE', env('LOG_MCP_ROUTE', '/mcp/logs')),
        ),
        'max_request_bytes' => 65536,
        // Null inherits the reader paths and files. Set either value to expose a
        // narrower set through the MCP server.
        'paths' => null,
        'files' => null,
    ],
];
