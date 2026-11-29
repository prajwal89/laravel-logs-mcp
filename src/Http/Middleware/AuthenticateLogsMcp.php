<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Prajwal89\LaravelLogsMcp\Support\BearerKeyMatches;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateLogsMcp
{
    public function __construct(private readonly Repository $config) {}

    /**
     * Gate the web transport. The route is loaded only when web_enabled is
     * true, so the 404 here covers a route that was loaded by hand.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!(bool) $this->config->get('laravel-logs-mcp.mcp.web_enabled')) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $token = $request->bearerToken();
        $keyHashes = (array) $this->config->get('laravel-logs-mcp.mcp.key_hashes', []);

        if (!BearerKeyMatches::check($token, $keyHashes)) {
            return response()->json(['message' => 'Invalid or missing API key.'], 401)
                ->header('WWW-Authenticate', 'Bearer realm="laravel-logs-mcp"')
                ->header('Cache-Control', 'no-store');
        }

        if ($request->isMethod('POST')) {
            if (!$request->isJson()) {
                return response()->json(['message' => 'Content-Type must be application/json.'], 415)
                    ->header('Cache-Control', 'no-store');
            }

            if (!$request->accepts('application/json')) {
                return response()->json(['message' => 'Accept must include application/json.'], 406)
                    ->header('Cache-Control', 'no-store');
            }

            $maxRequestBytes = (int) $this->config->get('laravel-logs-mcp.mcp.max_request_bytes', 65536);

            if (strlen($request->getContent()) > $maxRequestBytes) {
                return response()->json(['message' => 'Request body is too large.'], 413)
                    ->header('Cache-Control', 'no-store');
            }
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
