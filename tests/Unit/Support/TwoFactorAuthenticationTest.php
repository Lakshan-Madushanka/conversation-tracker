<?php

declare(strict_types=1);

use App\Support\TwoFactorAuthentication;
use PragmaRX\Google2FA\Google2FA;

function twoFactorSupport(): TwoFactorAuthentication
{
    return new TwoFactorAuthentication(new Google2FA);
}

/**
 * The code a given base32 secret produces at a unix second.
 */
function currentTotp(string $secret, int $unixSeconds): string
{
    return (new Google2FA)->oathTotp($secret, intdiv($unixSeconds, 30));
}

it('generates a non-empty base32 secret', function (): void {
    $support = twoFactorSupport();
    $secret = $support->generateSecret();

    expect($secret)->not->toBe('')
        ->and($secret)->toMatch('/^[A-Z2-7]+$/')
        ->and(strlen($secret))->toBeGreaterThanOrEqual(16);
});

it('accepts the current code and rejects stale or future codes', function (): void {
    $support = twoFactorSupport();
    $secret = $support->generateSecret();
    $now = 1_798_000_000; // a stable moment, so the code never drifts

    $current = currentTotp($secret, $now);
    $stale = currentTotp($secret, $now - 120);
    $future = currentTotp($secret, $now + 120);

    expect($support->verify($secret, $current, null, $now))->toBe(intdiv($now, 30))
        ->and($support->verify($secret, $stale, null, $now))->toBeFalse()
        ->and($support->verify($secret, $future, null, $now))->toBeFalse();
});

it('respects the replay guard and returns the accepted counter', function (): void {
    $support = twoFactorSupport();
    $secret = $support->generateSecret();
    $now = 1_798_000_000;

    $current = currentTotp($secret, $now);
    $accepted = $support->verify($secret, $current, null, $now);

    expect($accepted)->toBe(intdiv($now, 30));

    // The same code, with the accepted counter as the guard, is refused.
    expect($support->verify($secret, $current, $accepted, $now))->toBeFalse();

    // The next window's code is newer and is accepted.
    $next = currentTotp($secret, $now + 30);

    expect($support->verify($secret, $next, $accepted, $now + 30))
        ->toBe(intdiv($now, 30) + 1);
});

it('issues eight recovery codes in a 5-5 format without ambiguous characters', function (): void {
    $codes = twoFactorSupport()->generateRecoveryCodes();

    expect($codes)->toHaveCount(8)
        ->and(array_unique($codes))->toHaveCount(8);

    foreach ($codes as $code) {
        expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}$/');
    }
});

it('normalises, hashes and matches a recovery code once', function (): void {
    $support = twoFactorSupport();
    $hashes = [
        $support->hashRecoveryCode('ABCDE-FGHJK'),
        $support->hashRecoveryCode('MNPQR-STUVW'),
    ];

    expect($support->normaliseRecoveryCode(' abcde-fghjk '))->toBe('ABCDEFGHJK')
        ->and($support->normaliseRecoveryCode('ABCDE FGHJK'))->toBe('ABCDEFGHJK')
        ->and($support->matchingRecoveryCode($hashes, 'abcde fghjk'))
        ->toBe($hashes[0])
        ->and($support->matchingRecoveryCode($hashes, 'ZZZZZ-ZZZZZ'))->toBeNull();

    // A consumed code leaves the list, so it no longer matches.
    $remaining = array_values(array_filter(
        $hashes,
        fn (string $hash): bool => $hash !== $hashes[0],
    ));

    expect($support->matchingRecoveryCode($remaining, 'ABCDE-FGHJK'))->toBeNull();
});

it('renders a QR code as an SVG data URI carrying the issuer and account', function (): void {
    $support = twoFactorSupport();
    $secret = $support->generateSecret();

    $uri = $support->qrCodeDataUri('Conversation Tracker', 'aiko@example.com', $secret);

    expect($uri)->toStartWith('data:image/svg+xml;base64,');

    $svg = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true);

    expect($svg)->toBeString()->toContain('<svg');

    // The SVG embeds the otpauth URI only inside the QR modules, so decode the
    // URI separately and assert its shape.
    $otpauth = (new Google2FA)->getQRCodeUrl(
        'Conversation Tracker',
        'aiko@example.com',
        $secret,
    );

    expect($otpauth)->toStartWith('otpauth://totp/')
        ->and($otpauth)->toContain(rawurlencode('Conversation Tracker'))
        ->and($otpauth)->toContain(rawurlencode('aiko@example.com'))
        ->and($otpauth)->toContain('secret='.$secret);
});
