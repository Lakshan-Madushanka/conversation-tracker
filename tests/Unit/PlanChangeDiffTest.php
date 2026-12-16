<?php

declare(strict_types=1);

use App\Support\PlanChangeDiff;

/**
 * A plan snapshot in the shape the diff compares.
 *
 * @param  array<string, mixed>  $overrides
 * @return array{name: string, label: string|null, price_cents: int, credits: int, credit_value: string, description: string|null, features: list<string>}
 */
function diffMaterial(array $overrides = []): array
{
    return [
        'name' => 'Starter',
        'label' => 'Getting started',
        'price_cents' => 500,
        'credits' => 500,
        'credit_value' => '0.01',
        'description' => 'For the occasional session.',
        'features' => ['500 credits each month', 'Notebook exports'],
        ...$overrides,
    ];
}

it('writes an old to new line for each field that moved', function (): void {
    $lines = PlanChangeDiff::lines(diffMaterial(), diffMaterial([
        'name' => 'Starter Lite',
        'label' => 'A lighter start',
        'price_cents' => 400,
        'credits' => 400,
        'credit_value' => '0.02',
        'description' => 'A shorter intro to the practice.',
    ]));

    expect($lines)->toBe([
        'Name: Starter → Starter Lite',
        'Tagline: Getting started → A lighter start',
        'Price: $5.00 → $4.00 per month',
        'Monthly credits: 500 → 400',
        'Cost per credit: $0.01 → $0.02',
        'Description updated',
    ]);
});

it('separates a tagline appearing from one being replaced', function (): void {
    expect(PlanChangeDiff::lines(diffMaterial(['label' => null]), diffMaterial()))
        ->toBe(['Tagline added: Getting started'])
        ->and(PlanChangeDiff::lines(diffMaterial(), diffMaterial(['label' => '   '])))
        ->toBe(['Tagline removed']);
});

it('names the benefits the plan gained and lost', function (): void {
    $lines = PlanChangeDiff::lines(diffMaterial(), diffMaterial([
        'features' => ['Notebook exports', 'Priority reviews'],
    ]));

    expect($lines)->toBe([
        'Now included: Priority reviews',
        'No longer included: 500 credits each month',
    ]);
});

it('reads reordered and padded benefits as unchanged', function (): void {
    expect(PlanChangeDiff::lines(diffMaterial(), diffMaterial([
        'features' => ['  Notebook exports  ', '500 credits each month', '', '   '],
    ])))->toBeNull();
});

it('reads equivalent decimal strings as the same cost per credit', function (): void {
    expect(PlanChangeDiff::lines(diffMaterial(['credit_value' => '0.010']), diffMaterial(['credit_value' => '0.01'])))
        ->toBeNull();
});

it('stays silent when only the catalogue arrangement or a blank description moved', function (): void {
    expect(PlanChangeDiff::lines(diffMaterial(['description' => null]), diffMaterial(['description' => ''])))
        ->toBeNull()
        ->and(PlanChangeDiff::lines(diffMaterial(), diffMaterial()))->toBeNull();
});
