<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Checks a password against the haveibeenpwned range API.
 *
 * The framework's built-in verifier quietly passes when the remote list cannot
 * be read. Here an outage is a refusal with a calm retry message, so a
 * production build never accepts an unchecked password because the network
 * happened to be down.
 */
final readonly class BreachListVerifier implements UncompromisedVerifier
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    public function __construct(private Factory $http) {}

    /**
     * @param  array{value?: mixed, threshold?: mixed}  $data
     */
    public function verify($data): bool
    {
        $value = (string) ($data['value'] ?? '');
        $threshold = (int) ($data['threshold'] ?? 0);

        if ($value === '') {
            return false;
        }

        $hash = strtoupper(sha1($value));
        $prefix = substr($hash, 0, 5);

        try {
            $response = $this->http
                ->withHeaders(['Add-Padding' => 'true'])
                ->connectTimeout(3)
                ->timeout(5)
                ->get(self::RANGE_URL.$prefix);
        } catch (Throwable) {
            throw $this->unavailable();
        }

        if (! $response->successful()) {
            throw $this->unavailable();
        }

        foreach (preg_split('/\r?\n/', $response->body()) ?: [] as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }

            [$suffix, $count] = explode(':', $line, 2);

            if ($prefix.strtoupper(trim($suffix)) === $hash && (int) $count > $threshold) {
                return false;
            }
        }

        return true;
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages([
            'password' => 'We could not check that password right now. Please try again.',
        ]);
    }
}
