<?php

declare(strict_types=1);

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

/**
 * The app's one doorway to TOTP and recovery codes.
 *
 * The secret never leaves this class unencrypted by the model, and a code is
 * only ever compared inside the library. Everything here is deterministic for
 * a given moment and secret, so a test can pin the clock without waiting for
 * the next window.
 */
final readonly class TwoFactorAuthentication
{
    /** Eight codes, long enough to type but short enough to read aloud. */
    public const int RECOVERY_CODE_COUNT = 8;

    /** Five characters, a dash, five more, from an unambiguous alphabet. */
    private const int RECOVERY_GROUP_LENGTH = 5;

    /** No 0/O, 1/I/L: the pairs people mistype when copying a code. */
    private const string RECOVERY_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** One step either side of now, so a slightly fast clock still works. */
    private const int VERIFY_WINDOW = 1;

    /** The TOTP period in seconds. Two-factor codes change every 30s. */
    private const int PERIOD_SECONDS = 30;

    public function __construct(
        private Google2FA $google2fa,
    ) {}

    /** A fresh base32 secret for an authenticator app. */
    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(16);
    }

    /**
     * Verify a six-digit code against the secret.
     *
     * The accepted value is the TOTP counter, not a wall-clock second: it is
     * stored as the replay guard, so the same code cannot be used twice even
     * inside its window.
     *
     * @param  int|null  $lastUsedAt  the counter from the last accepted code
     * @param  int|null  $now  unix seconds, for tests; defaults to the app clock
     * @return int|false the accepted counter, or false
     */
    public function verify(
        string $secret,
        string $code,
        ?int $lastUsedAt,
        ?int $now = null,
    ): int|false {
        $counter = intdiv($now ?? now()->getTimestamp(), self::PERIOD_SECONDS);

        $accepted = $this->google2fa->verifyKeyNewer(
            $secret,
            $code,
            $lastUsedAt ?? 0,
            self::VERIFY_WINDOW,
            $counter,
        );

        // The library reports a match as the accepted counter and a miss as
        // false; anything else is treated as a miss so the guard never advances.
        return is_int($accepted) ? $accepted : false;
    }

    /**
     * A QR code as an SVG data URI, ready for an <img> tag.
     *
     * The QR is rendered on the server, so no QR JavaScript ships to the
     * browser and the secret never travels as a separate request.
     */
    public function qrCodeDataUri(
        string $issuer,
        string $accountEmail,
        string $secret,
    ): string {
        $uri = $this->google2fa->getQRCodeUrl($issuer, $accountEmail, $secret);

        $renderer = new ImageRenderer(
            new RendererStyle(240, 1),
            new SvgImageBackEnd,
        );

        $svg = (new Writer($renderer))->writeString($uri);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * Eight recovery codes in a 5-5 format, generated with a cryptographic
     * source so they cannot be guessed from the secret.
     *
     * @return list<string>
     */
    public function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($index = 0; $index < self::RECOVERY_CODE_COUNT; $index++) {
            $codes[] = $this->randomGroup()
                .'-'
                .$this->randomGroup();
        }

        return $codes;
    }

    /** The stored form of a recovery code: SHA-256 of its normalised value. */
    public function hashRecoveryCode(string $code): string
    {
        return hash('sha256', $this->normaliseRecoveryCode($code));
    }

    /** Uppercase without spaces or dashes, so typing variants still match. */
    public function normaliseRecoveryCode(string $code): string
    {
        $normalised = preg_replace('/[\s-]+/', '', $code) ?? $code;

        return mb_strtoupper(trim($normalised));
    }

    /**
     * Find the stored hash that matches the learner's recovery code.
     *
     * @param  list<string>  $hashes
     * @return string|null the matching stored hash, or null
     */
    public function matchingRecoveryCode(array $hashes, string $input): ?string
    {
        $candidate = $this->hashRecoveryCode($input);

        foreach ($hashes as $hash) {
            if (hash_equals($hash, $candidate)) {
                return $hash;
            }
        }

        return null;
    }

    private function randomGroup(): string
    {
        $group = '';
        $max = strlen(self::RECOVERY_ALPHABET) - 1;

        for ($index = 0; $index < self::RECOVERY_GROUP_LENGTH; $index++) {
            $group .= self::RECOVERY_ALPHABET[random_int(0, $max)];
        }

        return $group;
    }
}
