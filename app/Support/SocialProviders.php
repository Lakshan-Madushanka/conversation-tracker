<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The providers the app offers for social sign-in.
 *
 * The order comes from configuration, and each provider is named by a calm
 * label the screens can show. A provider that is not listed is never offered,
 * even if its credentials exist in the environment.
 */
final class SocialProviders
{
    /** @return array<string, string> provider key => label */
    public static function enabled(): array
    {
        $configured = config('services.social.providers', []);

        if (! is_array($configured)) {
            return [];
        }

        $keys = array_values(array_filter(
            $configured,
            fn (mixed $provider): bool => is_string($provider) && $provider !== '',
        ));

        $labels = array_map(self::label(...), $keys);

        return array_combine($keys, $labels);
    }

    public static function isEnabled(string $provider): bool
    {
        return array_key_exists($provider, self::enabled());
    }

    /**
     * Whether the provider has the credentials needed to start a round trip.
     *
     * A listed provider without credentials is never offered as a way in: the
     * round trip would leave the app for the provider's own error page. A
     * learner who connected the provider earlier can still see it and
     * disconnect it.
     */
    public static function hasCredentials(string $provider): bool
    {
        $clientId = config('services.'.$provider.'.client_id');
        $clientSecret = config('services.'.$provider.'.client_secret');

        return is_string($clientId) && $clientId !== ''
            && is_string($clientSecret) && $clientSecret !== '';
    }

    public static function label(string $provider): string
    {
        return match ($provider) {
            'google' => 'Google',
            default => Str::headline($provider),
        };
    }
}
