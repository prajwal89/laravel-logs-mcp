<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Exceptions;

/** @internal */
class StaleCursorException extends LogReaderException
{
    public static function versionNotSupported(): self
    {
        return new self('The cursor version is not supported.');
    }

    public static function forAnotherFile(): self
    {
        return new self('The cursor belongs to another log file.');
    }

    public static function fileShrank(): self
    {
        return new self('The log file changed after the cursor was issued.');
    }

    public static function headerMismatch(): self
    {
        return new self('The log file was rewritten after the cursor was issued.');
    }

    public static function malformed(): self
    {
        return new self('The cursor is malformed.');
    }
}
