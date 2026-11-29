<?php

declare(strict_types=1);

// Loaded by LaravelLogsMcpServiceProvider only when a transport is enabled and
// laravel/mcp is installed. The local transport is enabled by default because
// stdio has no network socket. The web transport needs a bearer key and runs
// the throttle before authentication, so a flood is limited even when every
// key is wrong.

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Prajwal89\LaravelLogsMcp\Http\Middleware\AuthenticateLogsMcp;
use Prajwal89\LaravelLogsMcp\Mcp\Servers\LogsServer;

$mcp = (array) config('laravel-logs-mcp.mcp', []);
$path = trim((string) ($mcp['route'] ?? ''), '/');
$path = $path === '' ? '/mcp/logs' : '/' . $path;
$limiter = (string) ($mcp['rate_limiter'] ?? 'laravel-logs-mcp');

if ((bool) ($mcp['web_enabled'] ?? false)) {
    $endpoint = null;

    Route::middleware(['throttle:' . $limiter, AuthenticateLogsMcp::class])->group(function () use (&$endpoint, $path): void {
        $endpoint = Mcp::web($path, LogsServer::class)->name('laravel-logs-mcp.endpoint');
    });

    // laravel/mcp registers AddWwwAuthenticateHeader globally and rewrites the
    // header on any 401 whose route also lists it. Dropping it from this route
    // keeps the realm below, and the global instance then does nothing.
    if ($endpoint instanceof Illuminate\Routing\Route) {
        $endpoint->action['middleware'] = array_values(array_filter(
            (array) ($endpoint->action['middleware'] ?? []),
            static fn (string $middleware): bool => $middleware !== AddWwwAuthenticateHeader::class,
        ));
    }
}

if ((bool) ($mcp['local_enabled'] ?? false)) {
    Mcp::local((string) ($mcp['server_name'] ?? 'logs'), LogsServer::class);
}
