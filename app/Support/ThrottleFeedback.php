<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The one answer every named limiter gives past its budget.
 *
 * The learner stays on the screen they were using, the message lands where a
 * field error already lands, and the response keeps its 429 status so a client
 * can still tell "try later" from "that failed". The wait is read from the
 * limiter's own Retry-After header, never invented, and the number of attempts
 * left is never disclosed.
 */
final class ThrottleFeedback
{
    /**
     * The routes that accept a recovery code where an authenticator code would
     * otherwise be expected.
     *
     * @var list<string>
     */
    private const array TWO_FACTOR_ROUTES = [
        'two-factor.challenge.store',
        'settings.security.two-factor.destroy',
        'settings.security.two-factor.recovery-codes',
    ];

    /**
     * @param  array<string, mixed>  $headers
     */
    public static function respond(Request $request, array $headers): RedirectResponse
    {
        $seconds = self::seconds($headers);
        $message = self::message($seconds);
        $field = self::field($request);

        $response = redirect()->back();

        if ($field === null) {
            $response->with('status', $message);
        } else {
            $response->withErrors([$field => $message]);
        }

        $response->with('throttle', [
            'seconds' => $seconds,
            'field' => $field,
            'message' => $message,
        ]);

        // A back() redirect is a 302 by default; the learner-facing answer is
        // still "too many requests", and the retry window travels with it.
        $response->setStatusCode(429);
        $response->headers->set('Retry-After', (string) $seconds);

        return $response;
    }

    public static function message(int $seconds): string
    {
        return sprintf(
            'Too many attempts. Try again in %d %s.',
            $seconds,
            $seconds === 1 ? 'second' : 'seconds',
        );
    }

    /** Where the message belongs, read from the route the learner used. */
    public static function field(Request $request): ?string
    {
        $route = $request->route();
        $name = $route?->getName();

        // Two-factor screens accept either form of code. The one the learner
        // just sent is the field the message belongs beside.
        if (
            in_array($name, self::TWO_FACTOR_ROUTES, true)
            && $request->filled('recovery_code')
            && ! $request->filled('code')
        ) {
            return 'recovery_code';
        }

        return match ($name) {
            'login.store',
            'register.store',
            'password.email',
            'settings.account.email' => 'email',

            'password.store',
            'password.confirm.store',
            'settings.security.password.set' => 'password',

            'settings.security.password' => 'current_password',

            'two-factor.challenge.store',
            'settings.security.two-factor.setup.store',
            'settings.security.two-factor.confirm',
            'settings.security.two-factor.destroy',
            'settings.security.two-factor.recovery-codes' => 'code',

            // Verification links and social legs have no form behind them.
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private static function seconds(array $headers): int
    {
        $retryAfter = $headers['Retry-After'] ?? $headers['retry-after'] ?? null;

        return max(1, (int) ($retryAfter ?? 60));
    }
}
