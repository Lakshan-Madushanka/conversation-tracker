<?php

declare(strict_types=1);

use App\Support\SessionToken;

it('names a session by its sha-256 hash', function (): void {
    expect(SessionToken::publicId('session-abc'))
        ->toBe(hash('sha256', 'session-abc'))
        ->toHaveLength(64);
});

it('never names two sessions the same way', function (): void {
    expect(SessionToken::publicId('first'))
        ->not->toBe(SessionToken::publicId('second'));
});

it('cannot be turned back into the raw session id', function (): void {
    $raw = 'a-raw-database-session-id';
    $public = SessionToken::publicId($raw);

    expect($public)->not->toBe($raw)
        ->and($public)->not->toContain($raw);
});
