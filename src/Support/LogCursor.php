<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Support;

use JsonException;
use Prajwal89\LaravelLogsMcp\Exceptions\StaleCursorException;

/** @internal */
final class LogCursor
{
    public const VERSION = 1;

    public static function encode(string $file, int $size, int $offset, string $headerLine): string
    {
        $payload = (string) json_encode([
            'v' => self::VERSION,
            'f' => $file,
            's' => $size,
            'o' => $offset,
            'h' => self::hash($headerLine),
        ]);

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    public static function hash(string $headerLine): string
    {
        return hash('crc32b', $headerLine);
    }

    /**
     * @return array{v: int, f: string, s: int, o: int, h: string}
     *
     * @throws StaleCursorException
     */
    public static function decode(string $cursor): array
    {
        $encoded = strtr($cursor, '-_', '+/');
        $remainder = strlen($encoded) % 4;

        if ($remainder !== 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }

        $json = base64_decode($encoded, true);

        if (!is_string($json) || $json === '') {
            throw StaleCursorException::malformed();
        }

        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw StaleCursorException::malformed();
        }

        if (!is_array($data)) {
            throw StaleCursorException::malformed();
        }

        if (($data['v'] ?? null) !== self::VERSION) {
            throw StaleCursorException::versionNotSupported();
        }

        $file = $data['f'] ?? null;
        $size = $data['s'] ?? null;
        $offset = $data['o'] ?? null;
        $hash = $data['h'] ?? null;

        if (!is_string($file) || !is_int($size) || !is_int($offset) || !is_string($hash)) {
            throw StaleCursorException::malformed();
        }

        return ['v' => self::VERSION, 'f' => $file, 's' => $size, 'o' => $offset, 'h' => $hash];
    }
}
