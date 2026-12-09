<?php

declare(strict_types=1);

use App\Support\SocialProviders;
use Tests\TestCase;

uses(TestCase::class);

it('offers the providers configured for this app, in order', function (): void {
    config(['services.social.providers' => ['google']]);

    expect(SocialProviders::enabled())->toBe(['google' => 'Google'])
        ->and(SocialProviders::isEnabled('google'))->toBeTrue()
        ->and(SocialProviders::isEnabled('github'))->toBeFalse();
});

it('knows whether a provider can start a round trip', function (): void {
    config([
        'services.google.client_id' => 'an-id',
        'services.google.client_secret' => 'a-secret',
    ]);

    expect(SocialProviders::hasCredentials('google'))->toBeTrue();

    config(['services.google.client_secret' => null]);

    expect(SocialProviders::hasCredentials('google'))->toBeFalse();

    config([
        'services.google.client_id' => '',
        'services.google.client_secret' => 'a-secret',
    ]);

    expect(SocialProviders::hasCredentials('google'))->toBeFalse();
});

it('names a later provider from its key without a schema change', function (): void {
    config(['services.social.providers' => ['google', 'github', 'microsoft_entra']]);

    expect(SocialProviders::enabled())->toBe([
        'google' => 'Google',
        'github' => 'Github',
        'microsoft_entra' => 'Microsoft Entra',
    ]);
});

it('offers nothing when no provider is configured', function (mixed $configured): void {
    config(['services.social.providers' => $configured]);

    expect(SocialProviders::enabled())->toBe([])
        ->and(SocialProviders::isEnabled('google'))->toBeFalse();
})->with([
    'empty list' => [[]],
    'not a list' => ['google'],
    'blank keys' => [['']],
    'mixed junk' => [[null, 42, '']],
]);
