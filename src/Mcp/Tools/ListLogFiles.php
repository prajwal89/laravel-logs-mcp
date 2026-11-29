<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Prajwal89\LaravelLogsMcp\LogFileLocator;
use Prajwal89\LaravelLogsMcp\ValueObjects\LogFile;

#[Name('list_log_files')]
#[Description("List the allowlisted log files, newest first. Each file reports its name, byte size, modified time, and whether it is today's file. The absolute path is never returned.")]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ListLogFiles extends Tool
{
    public function __construct(private readonly LogFileLocator $locator) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        return Response::structured([
            'files' => array_map(
                static fn (LogFile $file): array => $file->toArray(),
                $this->locator->list(),
            ),
        ]);
    }
}
