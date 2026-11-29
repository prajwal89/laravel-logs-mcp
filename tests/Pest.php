<?php

declare(strict_types=1);

use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Mcp\Server\Testing\TestResponse;
use Prajwal89\LaravelLogsMcp\Tests\TestCase;

require_once __DIR__ . '/Support/temp-dir.php';

uses(TestCase::class)->in(__DIR__ . '/Feature', __DIR__ . '/Unit');

// laravel/mcp 1.1 does not ship assertStructuredContentPath. Provide the same
// assertion there so the suite runs on every supported MCP version.
if (!method_exists(TestResponse::class, 'assertStructuredContentPath')) {
    TestResponse::macro('assertStructuredContentPath', function (string $path, mixed $expected): TestResponse {
        return $this->assertStructuredContent(
            fn (AssertableJson $json) => $json->where($path, $expected)->etc(),
        );
    });
}
