<?php

declare(strict_types=1);

use App\Support\PricingSyncDiff;

/**
 * @param  numeric-string  $input
 * @param  numeric-string  $output
 * @param  numeric-string|null  $cachedInput
 * @return array<string, mixed>
 */
function diffEntry(
    string $input,
    string $output,
    string $model = 'gpt-5-mini',
    ?string $cachedInput = null,
): array {
    return [
        'provider' => 'openai',
        'model' => $model,
        'display_name' => null,
        'input_rate' => $input,
        'output_rate' => $output,
        'cached_input_rate' => $cachedInput,
    ];
}

/**
 * @param  numeric-string  $input
 * @param  numeric-string  $output
 * @param  numeric-string|null  $cachedInput
 * @return array{input_rate: numeric-string, output_rate: numeric-string, cached_input_rate: numeric-string|null}
 */
function pricedPair(string $input, string $output, ?string $cachedInput = null): array
{
    return [
        'input_rate' => $input,
        'output_rate' => $output,
        'cached_input_rate' => $cachedInput,
    ];
}

it('sorts entries into inserts, quiet updates and blocked jumps', function (): void {
    $current = [
        'openai:matched' => pricedPair('0.25', '2.00'),
        'openai:small' => pricedPair('0.25', '2.00'),
        'openai:jumped' => pricedPair('0.25', '2.00'),
    ];

    $plan = (new PricingSyncDiff)->plan($current, [
        diffEntry('0.25', '2.00', 'matched'),
        diffEntry('0.30', '2.00', 'small'),
        diffEntry('1.00', '2.00', 'jumped'),
        diffEntry('0.10', '0.80', 'brand-new'),
    ], '0.5');

    expect($plan['inserts'])->toHaveCount(1)
        ->and($plan['inserts'][0]['model'])->toBe('brand-new')
        ->and($plan['updates'])->toHaveCount(1)
        ->and($plan['updates'][0]['model'])->toBe('small')
        ->and($plan['blocked'])->toHaveCount(1)
        ->and($plan['blocked'][0]['model'])->toBe('jumped')
        ->and($plan['blocked'][0]['reason'])->toContain('input_rate');
});

it('treats a rise from zero as unbounded and blocks it', function (): void {
    $plan = (new PricingSyncDiff)->plan(
        ['openai:zero' => pricedPair('0.00', '2.00')],
        [diffEntry('0.25', '2.00', 'zero')],
        '0.5',
    );

    expect($plan['blocked'])->toHaveCount(1)
        ->and($plan['blocked'][0]['reason'])->toContain('zero');
});

it('lets a matching zero rate pass as unchanged', function (): void {
    $plan = (new PricingSyncDiff)->plan(
        ['openai:free' => pricedPair('0.00', '0.00')],
        [diffEntry('0.00', '0.00', 'free')],
        '0.5',
    );

    expect($plan['inserts'])->toBeEmpty()
        ->and($plan['updates'])->toBeEmpty()
        ->and($plan['blocked'])->toBeEmpty();
});

it('plans an update when only the cached input rate changes', function (): void {
    $plan = (new PricingSyncDiff)->plan(
        ['openai:cached' => pricedPair('0.25', '2.00', '0.20')],
        [diffEntry('0.25', '2.00', 'cached', '0.18')],
        '0.5',
    );

    expect($plan['updates'])->toHaveCount(1)
        ->and($plan['updates'][0]['cached_input_rate'])->toBe('0.18')
        ->and($plan['inserts'])->toBeEmpty()
        ->and($plan['blocked'])->toBeEmpty();
});

it('holds a cached input rate jump over the guard', function (): void {
    $plan = (new PricingSyncDiff)->plan(
        ['openai:cached' => pricedPair('0.25', '2.00', '0.10')],
        [diffEntry('0.25', '2.00', 'cached', '0.30')],
        '0.5',
    );

    expect($plan['blocked'])->toHaveCount(1)
        ->and($plan['blocked'][0]['reason'])->toContain('cached_input_rate');
});
