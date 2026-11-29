<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Exceptions;

/** @internal */
class LogFileNotAllowedException extends LogReaderException
{
    /**
     * The message names the rejected input, never a resolved server path.
     */
    public static function forName(string $name): self
    {
        return new self("The requested log file [{$name}] is not allowed.");
    }
}
