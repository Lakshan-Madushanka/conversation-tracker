<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The hand-rolled Cloudflare Turnstile check used by the public auth forms.
 *
 * A configured secret makes the challenge mandatory and is verified remotely.
 * Without a secret the challenge is skipped only in local/testing; everywhere
 * else it fails closed, so a misconfigured production build never accepts an
 * unchecked submission.
 */
final readonly class Turnstile
{
    private const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Whether a submitted token satisfies the challenge in this environment. */
    public function passes(?string $token, ?string $ip): bool
    {
        $secret = config('services.turnstile.secret_key');

        if (! is_string($secret) || $secret === '') {
            return app()->environment(['local', 'testing']);
        }

        return $this->verify($token, $ip);
    }

    /** Ask Cloudflare whether the token is genuine. */
    public function verify(?string $token, ?string $ip): bool
    {
        $secret = config('services.turnstile.secret_key');

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::VERIFY_URL, [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $ip,
                ]);
        } catch (Throwable $exception) {
            Log::warning('Turnstile verification could not be completed.', [
                'error' => $exception->getMessage(),
            ]);

            return false;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            Log::warning('Turnstile rejected a challenge.', [
                'status' => $response->status(),
                'errors' => $response->json('error-codes'),
            ]);

            return false;
        }

        return true;
    }
}
