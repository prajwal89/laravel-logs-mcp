<?php

declare(strict_types=1);

use Prajwal89\LaravelLogsMcp\Support\BearerKeyMatches;

it('accepts a token whose hash is in the list', function (): void {
    $token = 'lmcp_' . str_repeat('a', 64);

    expect(BearerKeyMatches::check($token, [hash('sha256', $token)]))->toBeTrue();
});

it('rejects a token whose hash is not in the list', function (): void {
    expect(BearerKeyMatches::check('lmcp_' . str_repeat('b', 64), [hash('sha256', 'lmcp_' . str_repeat('a', 64))]))->toBeFalse();
});

it('rejects a token shorter than thirty two characters', function (): void {
    $token = 'short-key';

    expect(BearerKeyMatches::check($token, [hash('sha256', $token)]))->toBeFalse();
});

it('rejects a token longer than five hundred twelve characters', function (): void {
    $token = 'lmcp_' . str_repeat('a', 600);

    expect(BearerKeyMatches::check($token, [hash('sha256', $token)]))->toBeFalse();
});

it('rejects when the hash list is empty', function (): void {
    expect(BearerKeyMatches::check('lmcp_' . str_repeat('a', 64), []))->toBeFalse();
});

it('rejects when the token is null', function (): void {
    expect(BearerKeyMatches::check(null, [hash('sha256', 'lmcp_' . str_repeat('a', 64))]))->toBeFalse();
});

it('skips a malformed hash and still matches the good one', function (): void {
    $token = 'lmcp_' . str_repeat('a', 64);

    expect(BearerKeyMatches::check($token, [str_repeat('0', 63), hash('sha256', $token)]))->toBeTrue();
});
