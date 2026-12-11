<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\UserAgreement;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the current agreement version and whether it is accepted', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('agreement.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('billing/Agreement')
            ->where('version', (string) config('billing.agreement_version'))
            ->where('accepted', false));
});

it('records the version, moment and address when the agreement is accepted', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('agreement.show'))
        ->post(route('agreement.store'), ['accepted' => true])
        ->assertRedirect(route('plans.index'))
        ->assertSessionHas('success', 'Agreement accepted.');

    $agreement = UserAgreement::query()->sole();

    expect($agreement->user_id)->toBe($user->id)
        ->and($agreement->agreement_version)->toBe((string) config('billing.agreement_version'))
        ->and($agreement->accepted_at)->not->toBeNull()
        ->and($agreement->ip_address)->toBe('127.0.0.1');
});

it('refuses an acceptance without the checkbox', function (): void {
    $this->post(route('agreement.store'), ['accepted' => false])
        ->assertSessionHasErrors('accepted');

    expect(UserAgreement::query()->count())->toBe(0);
});

it('keeps the first acceptance when the same version is accepted again', function (): void {
    $user = User::factory()->create();
    $acceptedAt = now()->startOfSecond()->subDay();

    $existing = $user->agreements()->create([
        'agreement_version' => (string) config('billing.agreement_version'),
        'accepted_at' => $acceptedAt,
        'ip_address' => '10.0.0.1',
    ]);

    $this->actingAs($user)
        ->post(route('agreement.store'), ['accepted' => true])
        ->assertRedirect(route('plans.index'));

    $agreement = UserAgreement::query()->sole();

    expect($agreement->id)->toBe($existing->id)
        ->and($agreement->accepted_at->equalTo($acceptedAt))->toBeTrue()
        ->and($agreement->ip_address)->toBe('10.0.0.1');
});
