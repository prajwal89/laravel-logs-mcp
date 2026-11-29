<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp\Support;

/** @internal */
final class BearerKeyMatches
{
    /**
     * Compare a bearer token against a list of SHA-256 hashes in constant time.
     *
     * A 256-bit random key has nothing to brute force, so a slow hash buys
     * nothing. Storing verifiers instead of credentials makes rotation a
     * configuration edit.
     *
     * @param  list<string>  $hashes
     */
    public static function check(?string $token, array $hashes): bool
    {
        if (!is_string($token) || strlen($token) < 32 || strlen($token) > 512) {
            return false;
        }

        $hash = hash('sha256', $token);

        foreach ($hashes as $allowedHash) {
            if (strlen($allowedHash) === 64 && hash_equals($allowedHash, $hash)) {
                return true;
            }
        }

        return false;
    }
}
