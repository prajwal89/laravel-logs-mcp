<?php

declare(strict_types=1);

use Laravel\Mcp\Facades\Mcp;
use Prajwal89\LaravelLogsMcp\LaravelLogsMcpServiceProvider;

require_once __DIR__ . '/../Support/temp-dir.php';

beforeEach(function (): void {
    $this->dir = logsMcpTempDir();
    $this->key = 'lmcp_' . str_repeat('a', 64);

    // A test-only path keeps these tests independent of any host application
    // route under /mcp/. It also exercises the configurable route setting.
    $this->endpoint = '/laravel-logs-mcp';
    $this->routeKey = 'laravel-logs-mcp';

    logsMcpLogFile($this->dir, 'laravel.log', '[2026-11-29 10:00:00] local.ERROR: endpoint entry');

    config([
        'laravel-logs-mcp.mcp.web_enabled' => true,
        'laravel-logs-mcp.mcp.local_enabled' => false,
        'laravel-logs-mcp.mcp.route' => $this->endpoint,
        'laravel-logs-mcp.mcp.key_hashes' => [hash('sha256', $this->key)],
        'laravel-logs-mcp.mcp.rate_limit' => 30,
        'laravel-logs-mcp.mcp.paths' => [$this->dir],
        'laravel-logs-mcp.mcp.files' => ['*.log'],
    ]);
});

afterEach(function (): void {
    logsMcpRemoveDir($this->dir);
});

function logReaderBootRoutes(): void
{
    (new LaravelLogsMcpServiceProvider(app()))->boot();
}

/**
 * @return array<string, mixed>
 */
function logReaderInitializePayload(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-11-25',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'test', 'version' => '1.0'],
        ],
    ];
}

it('exposes nothing when the web transport is disabled', function (): void {
    $response = $this->postJson($this->endpoint, logReaderInitializePayload());

    // A host application may own the path with a GET-only fallback route, which
    // turns an unknown POST into a 405 instead of a 404. Either way the log
    // endpoint must not answer or ask for a key.
    expect($response->status())->toBeIn([404, 405])
        ->and($response->getContent())->not->toContain('Invalid or missing API key')
        ->and($response->headers->get('WWW-Authenticate'))->toBeNull()
        ->and(Mcp::getWebServer($this->routeKey))->toBeNull();
});

it('registers the endpoint at the configured route', function (): void {
    logReaderBootRoutes();

    expect(Mcp::getWebServer($this->routeKey))->not->toBeNull()
        ->and(Mcp::getWebServer('mcp/logs'))->toBeNull();
});

it('returns 401 when enabled without a key hash', function (): void {
    logReaderBootRoutes();
    config(['laravel-logs-mcp.mcp.key_hashes' => []]);

    $response = $this->postJson($this->endpoint, logReaderInitializePayload());

    expect($response->status())->toBe(401)
        ->and($response->getContent())->not->toContain('LARAVEL_LOGS_MCP');
});

it('returns 401 and names the realm when no key is sent', function (): void {
    logReaderBootRoutes();

    $response = $this->postJson($this->endpoint, logReaderInitializePayload());

    expect($response->status())->toBe(401)
        ->and($response->headers->get('WWW-Authenticate'))->toContain('laravel-logs-mcp')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('returns 401 for a wrong key of a valid length', function (): void {
    logReaderBootRoutes();

    $response = $this->withHeader('Authorization', 'Bearer ' . ('lmcp_' . str_repeat('b', 64)))
        ->postJson($this->endpoint, logReaderInitializePayload());

    expect($response->status())->toBe(401);
});

it('returns 401 for a key shorter than thirty two characters', function (): void {
    logReaderBootRoutes();

    $response = $this->withHeader('Authorization', 'Bearer short-key')
        ->postJson($this->endpoint, logReaderInitializePayload());

    expect($response->status())->toBe(401);
});

it('accepts a valid key for initialize and lists both tools', function (): void {
    logReaderBootRoutes();

    $initialize = $this->withHeader('Authorization', 'Bearer ' . $this->key)
        ->postJson($this->endpoint, logReaderInitializePayload());

    expect($initialize->status())->toBe(200)
        ->and($initialize->getContent())->toContain('2025-11-25');

    $list = $this->withHeader('Authorization', 'Bearer ' . $this->key)
        ->postJson($this->endpoint, [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
            'params' => (object) [],
        ]);

    expect($list->status())->toBe(200)
        ->and($list->getContent())->toContain('list_log_files')
        ->and($list->getContent())->toContain('read_log_entries');
});

it('returns 415 for a non json content type', function (): void {
    logReaderBootRoutes();

    $response = $this->call(
        'POST',
        $this->endpoint,
        [],
        [],
        [],
        [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->key,
            'CONTENT_TYPE' => 'text/plain',
            'HTTP_ACCEPT' => 'application/json',
        ],
        '{}',
    );

    expect($response->status())->toBe(415);
});

it('returns 406 when the accept header excludes json', function (): void {
    logReaderBootRoutes();

    $response = $this->call(
        'POST',
        $this->endpoint,
        [],
        [],
        [],
        [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->key,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'text/html',
        ],
        '{}',
    );

    expect($response->status())->toBe(406);
});

it('returns 413 when the body exceeds the request limit', function (): void {
    logReaderBootRoutes();
    config(['laravel-logs-mcp.mcp.max_request_bytes' => 10]);

    $response = $this->call(
        'POST',
        $this->endpoint,
        [],
        [],
        [],
        [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->key,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ],
        '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}',
    );

    expect($response->status())->toBe(413);
});

it('returns 405 with Allow POST for a get request with a valid key', function (): void {
    logReaderBootRoutes();

    $response = $this->withHeader('Authorization', 'Bearer ' . $this->key)->get($this->endpoint);

    expect($response->status())->toBe(405)
        ->and($response->headers->get('Allow'))->toBe('POST');
});

it('throttles after the configured number of requests', function (): void {
    logReaderBootRoutes();
    config(['laravel-logs-mcp.mcp.rate_limit' => 2]);

    $this->withHeader('Authorization', 'Bearer ' . $this->key)->postJson($this->endpoint, logReaderInitializePayload());
    $this->withHeader('Authorization', 'Bearer ' . $this->key)->postJson($this->endpoint, logReaderInitializePayload());
    $third = $this->withHeader('Authorization', 'Bearer ' . $this->key)->postJson($this->endpoint, logReaderInitializePayload());

    expect($third->status())->toBe(429);
});

it('throttles before authentication', function (): void {
    logReaderBootRoutes();
    config(['laravel-logs-mcp.mcp.rate_limit' => 2]);

    $first = $this->postJson($this->endpoint, logReaderInitializePayload());
    $second = $this->postJson($this->endpoint, logReaderInitializePayload());
    $third = $this->postJson($this->endpoint, logReaderInitializePayload());

    expect($first->status())->toBe(401)
        ->and($second->status())->toBe(401)
        ->and($third->status())->toBe(429);
});

it('refuses to read outside the allowlisted file set', function (): void {
    logReaderBootRoutes();

    $response = $this->withHeader('Authorization', 'Bearer ' . $this->key)
        ->postJson($this->endpoint, [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'read_log_entries',
                'arguments' => ['file' => '../../.env'],
            ],
        ]);

    expect($response->getContent())->toContain('unknown_file')
        ->and($response->getContent())->not->toContain('APP_KEY');
});

it('sets no-store on every response including the 401', function (): void {
    logReaderBootRoutes();

    $response = $this->postJson($this->endpoint, logReaderInitializePayload());

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});
