<?php

declare(strict_types=1);

use App\Models\AiModel;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\PricingSyncAlert;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/**
 * @return array<string, mixed>
 */
function modelsDevModel(
    string $id = 'gpt-5-mini',
    string $input = '0.25',
    string $output = '2.00',
    ?string $cachedInput = null,
    string $name = 'GPT-5 mini',
): array {
    $inputCost = ['price' => $input];

    if ($cachedInput !== null) {
        $inputCost['cache'] = ['read' => $cachedInput];
    }

    return [
        'id' => $id,
        'name' => $name,
        'modalities' => ['input' => ['text'], 'output' => ['text']],
        'cost' => ['text' => [
            'input' => $inputCost,
            'output' => ['price' => $output],
        ]],
    ];
}

/**
 * @param  list<array<string, mixed>>  $openaiModels
 * @param  list<array<string, mixed>>  $googleModels
 */
function modelsDevCatalog(
    array $openaiModels = [],
    array $googleModels = [],
    int $openaiStatus = 200,
    int $googleStatus = 200,
): void {
    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/openai.json' => Http::response([
            'id' => 'openai',
            'models' => $openaiModels,
        ], $openaiStatus),
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([
            'id' => 'google',
            'models' => $googleModels,
        ], $googleStatus),
    ]);
}

beforeEach(function (): void {
    Notification::fake();
});

it('writes nothing when every catalog rate already matches', function (): void {
    User::factory()->admin()->create();
    AiModel::factory()->create();

    modelsDevCatalog([modelsDevModel()]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->count())->toBe(1);
});

it('inserts a new row only when a catalog rate actually changed', function (): void {
    User::factory()->admin()->create();
    $old = AiModel::factory()->create();

    modelsDevCatalog([modelsDevModel(input: '0.30')]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    $new = AiModel::query()->whereKeyNot($old->id)->sole();

    expect($old->refresh()->input_rate)->toBe('0.25000000')
        ->and($new->input_rate)->toBe('0.30000000')
        ->and($new->model)->toBe($old->model);

    $audit = AuditLog::query()->where('event', 'ai.pricing.sync')->sole();

    expect($audit->actor_type->value)->toBe('system')
        ->and($audit->attribute_changes['attributes']['version'])->toBe('models.dev/experimental/v2.0');
});

it('holds a jump over the guard and tells the admins without applying it', function (): void {
    $admin = User::factory()->admin()->create();
    AiModel::factory()->create();

    modelsDevCatalog([modelsDevModel(input: '5.00')]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->count())->toBe(1);

    Notification::assertSentTo($admin, PricingSyncAlert::class);
});

it('fails without applying changes when either provider catalog is unavailable', function (): void {
    $admin = User::factory()->admin()->create();
    $existing = AiModel::factory()->create();

    modelsDevCatalog(
        openaiModels: [modelsDevModel(input: '0.30')],
        googleStatus: 404,
    );

    $this->artisan('ai:sync-pricing')->assertFailed();

    expect(AiModel::query()->count())->toBe(1)
        ->and($existing->refresh()->input_rate)->toBe('0.25000000');

    Notification::assertSentTo($admin, PricingSyncAlert::class);
});

it('creates Gemini rates from the Google catalog and maps cached input pricing', function (): void {
    User::factory()->admin()->create();

    modelsDevCatalog(googleModels: [
        modelsDevModel(
            id: 'gemini-2.5-flash',
            input: '0.30',
            output: '2.50',
            cachedInput: '0.03',
            name: 'Gemini 2.5 Flash',
        ),
    ]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    $model = AiModel::query()->sole();

    expect($model->provider)->toBe('gemini')
        ->and($model->display_name)->toBe('Gemini 2.5 Flash')
        ->and($model->input_rate)->toBe('0.30000000')
        ->and($model->output_rate)->toBe('2.50000000')
        ->and($model->cached_input_rate)->toBe('0.03000000');

    Http::assertSent(fn ($request): bool => $request->url() ===
        'https://models.dev/experimental/v2.0/providers/google.json');
});

it('inserts a row when only the cached input rate changes', function (): void {
    User::factory()->admin()->create();
    $old = AiModel::factory()->create(['cached_input_rate' => '0.20000000']);

    modelsDevCatalog([modelsDevModel(cachedInput: '0.18')]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    $new = AiModel::query()->whereKeyNot($old->id)->sole();

    expect($old->refresh()->cached_input_rate)->toBe('0.20000000')
        ->and($new->cached_input_rate)->toBe('0.18000000')
        ->and($new->input_rate)->toBe('0.25000000')
        ->and($new->output_rate)->toBe('2.00000000');
});

it('does not import unpriced or non-text models from the catalogs', function (): void {
    User::factory()->admin()->create();

    modelsDevCatalog(openaiModels: [
        [
            'id' => 'unpriced',
            'modalities' => ['input' => ['text'], 'output' => ['text']],
        ],
        [
            'id' => 'image-only',
            'modalities' => ['input' => ['image/png'], 'output' => ['image']],
        ],
    ]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->count())->toBe(0);
});

it('never resurrects a pair an admin retired', function (): void {
    User::factory()->admin()->create();
    AiModel::factory()->retired()->create();

    modelsDevCatalog([modelsDevModel(input: '0.30')]);

    $this->artisan('ai:sync-pricing')->assertSuccessful();

    expect(AiModel::query()->count())->toBe(1)
        ->and(AiModel::query()->sole()->is_active)->toBeFalse();
});
