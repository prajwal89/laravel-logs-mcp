<?php

declare(strict_types=1);

namespace Prajwal89\LaravelLogsMcp;

/** @internal */
final readonly class Redactor
{
    /**
     * @param  array<string, bool>  $options
     */
    public function __construct(private array $options = [])
    {
        //
    }

    /**
     * Redact one entry body. The count lets a caller surface a spike.
     *
     * @return array{text: string, count: int}
     */
    public function redact(string $text): array
    {
        $count = 0;

        if ($this->enabled('emails')) {
            $text = $this->replace($text, '/([A-Za-z0-9._%+\-]+)@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/', static function (array $matches) use (&$count): string {
                $count++;

                return 'a***@' . $matches[2];
            });
        }

        if ($this->enabled('bearer_tokens')) {
            $text = $this->replace($text, '/\b(Bearer)\s+[A-Za-z0-9\-._~+\/]+=*/i', static function (array $matches) use (&$count): string {
                $count++;

                return $matches[1] . ' [redacted]';
            });
        }

        if ($this->enabled('key_prefixes')) {
            $text = $this->replace($text, '/\b(sk-|pk_live_|pk_test_|whsec_|ghp_|xoxb-|emcp_|lmcp_)[A-Za-z0-9_\-]{8,}/', static function (array $matches) use (&$count): string {
                $count++;

                return $matches[1] . '[redacted]';
            });
        }

        if ($this->enabled('credential_pairs')) {
            $text = $this->replace($text, '/\b(password|passwd|secret|token|api_key|apikey|authorization)(\s*[:=]\s*)("[^"]*"|\'[^\']*\'|[^\s,;&]+)/i', static function (array $matches) use (&$count): string {
                $count++;

                return $matches[1] . $matches[2] . '[redacted]';
            });
        }

        if ($this->enabled('public_ip_addresses')) {
            $text = $this->replace($text, '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', static function (array $matches) use (&$count): string {
                if (self::isPrivateIpv4($matches[0])) {
                    return $matches[0];
                }

                $count++;

                return '[redacted-ip]';
            });
        }

        return ['text' => $text, 'count' => $count];
    }

    private function enabled(string $option): bool
    {
        return $this->options[$option] ?? true;
    }

    /**
     * @param  callable(array<int, string>): string  $callback
     */
    private function replace(string $text, string $pattern, callable $callback): string
    {
        $result = preg_replace_callback($pattern, $callback, $text);

        return $result ?? $text;
    }

    private static function isPrivateIpv4(string $ip): bool
    {
        $octets = explode('.', $ip);

        foreach ($octets as $octet) {
            if ((int) $octet > 255) {
                return false;
            }
        }

        return str_starts_with($ip, '127.')
            || str_starts_with($ip, '10.')
            || str_starts_with($ip, '192.168.')
            || preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\./', $ip) === 1;
    }
}
