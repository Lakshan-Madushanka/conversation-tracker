<?php

declare(strict_types=1);

use App\Models\AiModel;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\PricingSyncAlert;
use Illuminate\Support\Facades\Notification;

/**
 * Writes a fixture price file and points the sync at it.
 *
 * @param  list<array<string, mixed>>  $models
 */
function priceFile(array $models, string $version = 'test-1'): string
{
    $path = storage_path('framework/testing/pricing-'.uniqid().'.json');

    file_put_contents($path, json_encode(['version' => $version, 'models' => $models], JSON_THROW_ON_ERROR));

    config(['billing.pricing_sync.source' => $path]);

    return $path;
}

/**
 * @return array<string, mixed>
 */
function priceEntry(string $input = '0.25', string $output = '2.00'): array
{
    return [
        'provider' => 'openai',
        'model' => 'gpt-5-mini',
        'display_name' => 'GPT-5 mini',
        'input_rate' => $input,
        'output_rate' => $output,
        'cached_input_rate' => null,
    ];
}

beforeEach(function (): void {
    Notification::fake();
});

afterEach(function (): void {
    foreach (glob(storage_path('framework/testing/pricing-*.json')) ?: [] as $file) {
        @unlink($file);
    }
});

it('writes nothing when every rate already matches', function (): void {
    User::factory()->admin()->create();
    AiModel::factory()->create();

    priceFile([priceEntry()]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->count())->toBe(1);
});

it('inserts a new row only when a rate actually changed', function (): void {
    User::factory()->admin()->create();
    $old = AiModel::factory()->create();

    priceFile([priceEntry(input: '0.30')], 'test-2');

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    $new = AiModel::query()->whereKeyNot($old->id)->sole();

    expect($old->refresh()->input_rate)->toBe('0.25000000')
        ->and($new->input_rate)->toBe('0.30000000')
        ->and($new->model)->toBe($old->model);

    $audit = AuditLog::query()->where('event', 'ai.pricing.sync')->sole();

    expect($audit->actor_type->value)->toBe('system')
        ->and($audit->attribute_changes['attributes']['version'])->toBe('test-2');
});

it('holds a jump over the guard and tells the admins without applying it', function (): void {
    $admin = User::factory()->admin()->create();
    AiModel::factory()->create();

    priceFile([priceEntry(input: '5.00')], 'test-3');

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->count())->toBe(1);

    Notification::assertSentTo($admin, PricingSyncAlert::class);
});

it('fails calmly on an unreadable file and changes nothing', function (): void {
    $admin = User::factory()->admin()->create();
    AiModel::factory()->create();

    config(['billing.pricing_sync.source' => storage_path('framework/testing/does-not-exist.json')]);

    $this->artisan('ai:sync-pricing')->assertFailed();

    expect(AiModel::query()->sole()->input_rate)->toBe('0.25000000');

    Notification::assertSentTo($admin, PricingSyncAlert::class);
});

it('adds a brand-new pair from the file', function (): void {
    User::factory()->admin()->create();

    priceFile([[
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'display_name' => 'Gemini 2.5 Flash',
        'input_rate' => '0.30',
        'output_rate' => '2.50',
        'cached_input_rate' => null,
    ]]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->sole()->provider)->toBe('gemini');
});

it('never resurrects a pair an admin retired', function (): void {
    User::factory()->admin()->create();
    AiModel::factory()->retired()->create();

    priceFile([priceEntry(input: '0.30')]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->count())->toBe(1)
        ->and(AiModel::query()->sole()->is_active)->toBeFalse();
});
