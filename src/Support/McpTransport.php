<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Support;

use Laravel\Mcp\Facades\Mcp;

/** @internal */
final class McpTransport
{
    /**
     * A transport is registered only when it is enabled and laravel/mcp is
     * installed. Without the class check, a consumer who sets the flag without
     * the package would get a fatal error at boot instead of a no-op.
     *
     * The caller passes the already-resolved config so this class stays free of
     * the global config() helper and can be tested on its own.
     *
     * @param  array<string, mixed>  $mcp
     */
    public static function enabled(array $mcp): bool
    {
        $transport = (bool) ($mcp['local_enabled'] ?? false) || (bool) ($mcp['web_enabled'] ?? false);

        return $transport && class_exists(Mcp::class);
    }
}
