<?php

declare(strict_types=1);

use Prajwal89\LaravelLogsMcp\Redactor;

it('redacts the local part of an email address', function (): void {
    $result = (new Redactor)->redact('Contact stephen@example.com for help.');

    expect($result['text'])->toContain('a***@example.com')
        ->and($result['text'])->not->toContain('stephen@')
        ->and($result['count'])->toBe(1);
});

it('redacts a bearer token', function (): void {
    $result = (new Redactor)->redact("curl -H 'Bearer abc123def456ghijkl' https://example.com");

    expect($result['text'])->toContain('Bearer [redacted]')
        ->and($result['text'])->not->toContain('abc123def456ghijkl');
});

it('redacts a known key prefix', function (): void {
    $result = (new Redactor)->redact('key sk-abcdefgh12345678 was rejected');

    expect($result['text'])->toContain('sk-[redacted]')
        ->and($result['text'])->not->toContain('sk-abcdefgh');
});

it('redacts a credential pair', function (): void {
    $result = (new Redactor)->redact('Request: password=hunter2&user=prajwal');

    expect($result['text'])->toContain('password=[redacted]')
        ->and($result['text'])->not->toContain('hunter2')
        ->and($result['text'])->toContain('user=prajwal');
});

it('redacts a public ipv4 address', function (): void {
    $result = (new Redactor)->redact('Client 203.0.113.7 disconnected');

    expect($result['text'])->toContain('[redacted-ip]')
        ->and($result['text'])->not->toContain('203.0.113.7');
});

it('keeps private and loopback ipv4 addresses', function (): void {
    $result = (new Redactor)->redact('127.0.0.1 10.1.2.3 172.16.5.4 192.168.1.5');

    expect($result['text'])->toBe('127.0.0.1 10.1.2.3 172.16.5.4 192.168.1.5')
        ->and($result['count'])->toBe(0);
});

it('leaves a line without secrets unchanged', function (): void {
    $line = '[2026-11-29 10:00:00] local.INFO: Tool page rendered in 42ms';
    $result = (new Redactor)->redact($line);

    expect($result['text'])->toBe($line)
        ->and($result['count'])->toBe(0);
});

it('respects a disabled pattern', function (): void {
    $result = (new Redactor(['emails' => false]))->redact('stephen@example.com');

    expect($result['text'])->toBe('stephen@example.com');
});

it('counts every replacement', function (): void {
    $result = (new Redactor)->redact('a@example.com b@example.com 203.0.113.9');

    expect($result['count'])->toBe(3);
});
