<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;

/**
 * php artisan laravel-logs-mcp:key
 *
 * Key generation does not require the MCP package to be installed.
 */
class GenerateKeyCommand extends Command
{
    protected $signature = 'laravel-logs-mcp:key';

    /** @var list<string> */
    protected $aliases = ['log-reader:generate-key'];

    protected $description = 'Generate an MCP client key and its configuration hash';

    public function __construct(private readonly Repository $config)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $key = 'lmcp_' . bin2hex(random_bytes(32));
        $route = trim((string) $this->config->get('laravel-logs-mcp.mcp.route', '/mcp/logs'), '/');
        $route = $route === '' ? '/mcp/logs' : '/' . $route;

        $this->line('Client API key (save securely; send as Authorization: Bearer <key>):');
        $this->line($key);
        $this->newLine();
        $this->line('Store only this hash in your environment:');
        $this->line('LARAVEL_LOGS_MCP_KEY_HASHES=' . hash('sha256', $key));
        $this->newLine();
        $this->line('Then enable the endpoint and rebuild the config cache:');
        $this->line('LARAVEL_LOGS_MCP_ENABLED=true');
        $this->line('php artisan config:cache');
        $this->newLine();
        $this->line('The endpoint is POST ' . $route . '.');

        return self::SUCCESS;
    }
}
