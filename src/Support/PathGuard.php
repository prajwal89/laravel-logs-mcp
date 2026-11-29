<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Support;

use Prajwal89\LaravelLogsMcp\Exceptions\LogFileNotAllowedException;

/** @internal */
final class PathGuard
{
    /**
     * Resolve a log file name inside one of the configured directories.
     *
     * The name is validated, the resolved path must stay inside a base
     * directory, symlinks are rejected, and the file must be a readable
     * regular file. Any failure throws without echoing the server path.
     *
     * @param  list<string>  $basePaths
     *
     * @throws LogFileNotAllowedException
     */
    public function resolve(string $name, array $basePaths): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.log$/', $name) !== 1) {
            throw LogFileNotAllowedException::forName($name);
        }

        foreach ($basePaths as $basePath) {
            if ($basePath === '') {
                continue;
            }

            $base = realpath($basePath);

            if ($base === false || !is_dir($base)) {
                continue;
            }

            $candidate = $base . DIRECTORY_SEPARATOR . $name;

            if (!file_exists($candidate) || is_link($candidate)) {
                continue;
            }

            $resolved = realpath($candidate);

            if ($resolved === false || !str_starts_with($resolved, $base . DIRECTORY_SEPARATOR)) {
                continue;
            }

            if (!is_file($resolved) || !is_readable($resolved)) {
                continue;
            }

            return $resolved;
        }

        throw LogFileNotAllowedException::forName($name);
    }
}
