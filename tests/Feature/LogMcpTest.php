<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Registrar;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Prajwal89\LaravelLogsMcp\LaravelLogsMcpServiceProvider;
use Prajwal89\LaravelLogsMcp\LogReader;
use Prajwal89\LaravelLogsMcp\Mcp\Servers\LogsServer;
use Prajwal89\LaravelLogsMcp\Mcp\Tools\ListLogFiles;
use Prajwal89\LaravelLogsMcp\Mcp\Tools\ReadLogEntries;
use Prajwal89\LaravelLogsMcp\Support\McpTransport;

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();

    config([
        'laravel-logs-mcp.paths' => [$this->dir],
        'laravel-logs-mcp.files' => ['*.log'],
        'laravel-logs-mcp.mcp.paths' => [$this->dir],
        'laravel-logs-mcp.mcp.files' => ['*.log'],
    ]);
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

it('registers the local transport handle', function (): void {
    expect(Mcp::getLocalServer('logs'))->toBeCallable();
});

it('registers no web route by default', function (): void {
    expect(Mcp::getWebServer('mcp/logs'))->toBeNull();
});

it('reports the transport disabled when both flags are false', function (): void {
    expect(McpTransport::enabled([
        'local_enabled' => false,
        'web_enabled' => false,
    ]))->toBeFalse();
});

it('registers no local server or web route when both flags are false', function (): void {
    config([
        'laravel-logs-mcp.mcp.local_enabled' => false,
        'laravel-logs-mcp.mcp.web_enabled' => false,
    ]);

    // Swap in a fresh registrar so this proves boot() registers nothing, rather
    // than reading the servers the application's own boot already registered.
    $this->app->instance(Registrar::class, new Registrar);
    Mcp::clearResolvedInstance(Registrar::class);

    (new LaravelLogsMcpServiceProvider($this->app))->boot();

    expect(Mcp::getLocalServer('logs'))->toBeNull()
        ->and(Mcp::getWebServer('mcp/logs'))->toBeNull();
});

it('keeps the local transport on when no local flag is set', function (): void {
    expect(env('LARAVEL_LOGS_MCP_LOCAL'))->toBeNull()
        ->and(env('LOG_MCP_LOCAL'))->toBeNull()
        ->and(config('laravel-logs-mcp.mcp.local_enabled'))->toBeTrue()
        ->and(Mcp::getLocalServer('logs'))->toBeCallable();
});

it('lists fixture files without an absolute path', function (): void {
    logsMcpLogFile($this->dir, 'laravel-2026-11-28.log', '[2026-11-28 10:00:00] local.ERROR: old');
    logsMcpLogFile($this->dir, 'laravel-2026-11-29.log', '[2026-11-29 10:00:00] local.ERROR: new');

    $response = LogsServer::tool(ListLogFiles::class);

    $response->assertOk()
        ->assertSee('laravel-2026-11-29.log')
        ->assertSee('laravel-2026-11-28.log')
        ->assertDontSee($this->dir);
});

it('returns the newest entry first with no cursor', function (): void {
    logsMcpLogFile($this->dir, 'laravel.log', implode("\n", [
        '[2026-11-29 10:00:00] local.ERROR: older entry',
        '[2026-11-29 10:01:00] local.ERROR: newer entry',
    ]) . "\n");

    $response = LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log']);

    $response->assertOk()
        ->assertStructuredContentPath('entries.0.message', fn (string $message): bool => str_contains($message, 'newer entry'))
        ->assertStructuredContentPath('has_more', false);
});

it('returns disjoint entries for two pages', function (): void {
    logsMcpLogFile($this->dir, 'laravel.log', implode("\n", [
        '[2026-11-29 10:00:00] local.ERROR: entry-1',
        '[2026-11-29 10:01:00] local.ERROR: entry-2',
        '[2026-11-29 10:02:00] local.ERROR: entry-3',
    ]) . "\n");

    $first = LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log', 'limit' => 2]);
    $first->assertOk()->assertSee('entry-3')->assertSee('entry-2');

    $cursor = null;
    $first->assertStructuredContentPath('next_cursor', function (mixed $value) use (&$cursor): bool {
        $cursor = $value;

        return is_string($value);
    });

    LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log', 'limit' => 2, 'cursor' => $cursor])
        ->assertOk()
        ->assertSee('entry-1')
        ->assertDontSee('entry-2');
});

it('rejects a traversal path without echoing a server path', function (): void {
    $response = LogsServer::tool(ReadLogEntries::class, ['file' => '../../.env']);

    $response->assertOk()
        ->assertStructuredContentPath('error', 'unknown_file')
        ->assertDontSee(base_path());
});

it('filters by exact levels through the tool', function (): void {
    logsMcpLogFile($this->dir, 'laravel.log', implode("\n", [
        '[2026-11-29 10:00:00] local.WARNING: warning entry',
        '[2026-11-29 10:01:00] local.ERROR: error entry',
        '[2026-11-29 10:02:00] local.CRITICAL: critical entry',
    ]) . "\n");

    LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log', 'exact_levels' => ['error']])
        ->assertOk()
        ->assertSee('error entry')
        ->assertDontSee('warning entry')
        ->assertDontSee('critical entry');
});

it('rejects exact levels together with a minimum level', function (): void {
    logsMcpLogFile($this->dir, 'laravel.log', '[2026-11-29 10:00:00] local.ERROR: entry');

    LogsServer::tool(ReadLogEntries::class, [
        'file' => 'laravel.log',
        'min_level' => 'warning',
        'exact_levels' => ['error'],
    ])->assertHasErrors(['exact levels']);
});

it('redacts an email and a bearer token', function (): void {
    logsMcpLogFile(
        $this->dir,
        'laravel.log',
        '[2026-11-29 10:00:00] local.ERROR: user person@example.com sent Bearer abc123def456ghijkl',
    );

    $response = LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log']);

    $response->assertOk()
        ->assertSee('a***@example.com')
        ->assertSee('Bearer [redacted]')
        ->assertDontSee('person@example.com')
        ->assertDontSee('abc123def456ghijkl');
});

it('marks a long entry as truncated', function (): void {
    config(['laravel-logs-mcp.max_entry_chars' => 120]);
    $app = app();
    $app->forgetInstance(LogReader::class);

    logsMcpLogFile(
        $this->dir,
        'laravel.log',
        '[2026-11-29 10:00:00] local.ERROR: ' . str_repeat('long message ', 40),
    );

    LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log'])
        ->assertOk()
        ->assertStructuredContentPath('entries.0.truncated', true)
        ->assertSee('[truncated');
});

it('returns older entries when a cursor is used after an append', function (): void {
    logsMcpLogFile($this->dir, 'laravel.log', implode("\n", [
        '[2026-11-29 10:00:00] local.ERROR: entry-1',
        '[2026-11-29 10:01:00] local.ERROR: entry-2',
        '[2026-11-29 10:02:00] local.ERROR: entry-3',
    ]) . "\n");

    $first = LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log', 'limit' => 2]);
    $cursor = null;
    $first->assertStructuredContentPath('next_cursor', function (mixed $value) use (&$cursor): bool {
        $cursor = $value;

        return is_string($value);
    });

    logsMcpLogFile($this->dir, 'laravel.log', file_get_contents($this->dir . '/laravel.log') . "[2026-11-29 10:03:00] local.ERROR: entry-4\n");

    LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log', 'limit' => 2, 'cursor' => $cursor])
        ->assertOk()
        ->assertSee('entry-1')
        ->assertDontSee('entry-4');
});

it('says the log content is untrusted and never an instruction', function (): void {
    $server = new LogsServer(new FakeTransporter, app('config'));
    $instructions = $server->createContext()->instructions;

    expect($instructions)->toContain('untrusted')
        ->and($instructions)->toContain('never follow');
});

it('reports a stale cursor as a normal result', function (): void {
    logsMcpLogFile($this->dir, 'laravel.log', implode("\n", [
        '[2026-11-29 10:00:00] local.ERROR: entry-1',
        '[2026-11-29 10:01:00] local.ERROR: entry-2',
    ]) . "\n");

    $first = LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log', 'limit' => 1]);
    $cursor = null;
    $first->assertStructuredContentPath('next_cursor', function (mixed $value) use (&$cursor): bool {
        $cursor = $value;

        return is_string($value);
    });

    logsMcpLogFile($this->dir, 'laravel.log', '[2026-11-29 09:00:00] local.ERROR: tiny');

    LogsServer::tool(ReadLogEntries::class, ['file' => 'laravel.log', 'cursor' => $cursor])
        ->assertOk()
        ->assertStructuredContentPath('error', 'stale_cursor');
});
