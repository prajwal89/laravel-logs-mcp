<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp;

use DateTimeImmutable;
use Prajwal89\LaravelLogsMcp\Exceptions\LogFileNotAllowedException;
use Prajwal89\LaravelLogsMcp\Support\PathGuard;
use Prajwal89\LaravelLogsMcp\ValueObjects\LogFile;

/** @internal */
final class LogFileLocator
{
    private readonly PathGuard $guard;

    /**
     * @param  list<string>  $paths
     * @param  list<string>  $patterns
     */
    public function __construct(
        private readonly array $paths,
        private readonly array $patterns = ['*.log'],
        private readonly ?DateTimeImmutable $now = null,
        ?PathGuard $guard = null,
    ) {
        $this->guard = $guard ?? new PathGuard;
    }

    /**
     * @return list<LogFile>
     */
    public function list(): array
    {
        $now = $this->now ?? new DateTimeImmutable('now');
        $startOfDay = $now->setTime(0, 0);

        $files = [];
        $seen = [];

        foreach ($this->paths as $basePath) {
            $base = realpath($basePath);

            if ($base === false || !is_dir($base)) {
                continue;
            }

            foreach ($this->patterns as $pattern) {
                $matches = glob($base . DIRECTORY_SEPARATOR . $pattern);

                if ($matches === false) {
                    continue;
                }

                foreach ($matches as $match) {
                    $name = basename($match);

                    try {
                        $path = $this->guard->resolve($name, [$base]);
                    } catch (LogFileNotAllowedException) {
                        continue;
                    }

                    if (isset($seen[$path])) {
                        continue;
                    }

                    $seen[$path] = true;
                    $modifiedAt = (new DateTimeImmutable)->setTimestamp((int) (filemtime($path) ?: 0));

                    $files[] = new LogFile(
                        name: $name,
                        path: $path,
                        bytes: (int) (filesize($path) ?: 0),
                        modifiedAt: $modifiedAt,
                        isCurrent: $modifiedAt->getTimestamp() >= $startOfDay->getTimestamp(),
                    );
                }
            }
        }

        usort(
            $files,
            static fn (LogFile $a, LogFile $b): int => [$b->modifiedAt->getTimestamp(), $b->name] <=> [$a->modifiedAt->getTimestamp(), $a->name],
        );

        return $files;
    }

    /**
     * @throws LogFileNotAllowedException
     */
    public function resolve(string $name): LogFile
    {
        $path = $this->guard->resolve($name, $this->paths);
        $modifiedAt = (new DateTimeImmutable)->setTimestamp((int) (filemtime($path) ?: 0));
        $now = $this->now ?? new DateTimeImmutable('now');

        return new LogFile(
            name: $name,
            path: $path,
            bytes: (int) (filesize($path) ?: 0),
            modifiedAt: $modifiedAt,
            isCurrent: $modifiedAt->getTimestamp() >= $now->setTime(0, 0)->getTimestamp(),
        );
    }
}
