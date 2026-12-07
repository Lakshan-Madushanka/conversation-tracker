<?php

declare(strict_types=1);

use App\Support\SocialAccountRules;

it('allows disconnecting while a password can still sign in', function (): void {
    expect(SocialAccountRules::canDisconnect(true, 1))->toBeTrue();
});

it('allows disconnecting while another provider remains', function (): void {
    expect(SocialAccountRules::canDisconnect(false, 2))->toBeTrue();
});

it('refuses to remove the only way in', function (): void {
    expect(SocialAccountRules::canDisconnect(false, 1))->toBeFalse();
});
