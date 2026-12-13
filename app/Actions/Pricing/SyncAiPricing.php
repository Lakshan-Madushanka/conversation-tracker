<?php

declare(strict_types=1);

namespace App\Actions\Pricing;

use App\Actions\Admin\InsertAiModelRate;
use App\Actions\Audit\RecordAudit;
use App\Enums\AiProvider;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\UserRole;
use App\Models\AiModel;
use App\Models\User;
use App\Notifications\PricingSyncAlert;
use App\Support\NumericString;
use App\Support\PricingSyncDiff;
use App\Support\PricingSyncOutcome;
use Illuminate\Support\Facades\Log;

/**
 * The daily pricing reconciliation behind ai:sync-pricing.
 *
 * Neither provider publishes an official pricing API, so the trusted source
 * is the versioned JSON file in the repository. The run inserts a new rate
 * row only when a rate actually changed, never edits an old row, never
 * resurrects a pair an admin retired, and holds back any jump over the
 * configured guard for an admin to apply by hand. A failed or blocked run
 * logs, notifies the admins, and leaves every current rate untouched.
 *
 * @phpstan-type PriceEntry array{provider: string, model: string, display_name: string|null, input_rate: numeric-string, output_rate: numeric-string, cached_input_rate: numeric-string|null}
 */
final readonly class SyncAiPricing
{
    public function __construct(
        private InsertAiModelRate $insertAiModelRate,
        private RecordAudit $recordAudit,
    ) {}

    public function handle(): PricingSyncOutcome
    {
        $source = (string) config('billing.pricing_sync.source');
        $threshold = (string) config('billing.pricing_sync.jump_threshold');

        $contents = @file_get_contents($source);

        if ($contents === false) {
            return $this->fail('The pricing file at '.$source.' could not be read.');
        }

        $decoded = json_decode($contents, true);

        if (! is_array($decoded)
            || ! isset($decoded['version']) || ! is_string($decoded['version'])
            || ! isset($decoded['models']) || ! is_array($decoded['models'])) {
            return $this->fail('The pricing file is not valid versioned JSON (a version string and a models list are required).');
        }

        $version = $decoded['version'];
        $entries = [];

        foreach ($decoded['models'] as $raw) {
            $entry = $this->normalise($raw);

            if ($entry === null) {
                return $this->fail('The pricing file holds an entry with a missing or invalid field, so nothing was applied.');
            }

            $entries[] = $entry;
        }

        // The newest row per pair speaks for that pair. A retired pair stays
        // retired: the sync reports it but never re-activates an admin choice.
        $latest = [];

        AiModel::query()
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->each(function (AiModel $row) use (&$latest): void {
                $latest[$row->provider.':'.$row->model] ??= $row;
            });

        $current = [];
        $retired = [];

        foreach ($latest as $key => $row) {
            if ($row->is_active) {
                $current[$key] = [
                    'input_rate' => NumericString::of($row->input_rate),
                    'output_rate' => NumericString::of($row->output_rate),
                ];
            } else {
                $retired[] = $key;
            }
        }

        $entries = array_values(array_filter(
            $entries,
            fn (array $entry): bool => ! in_array($entry['provider'].':'.$entry['model'], $retired, true),
        ));

        $plan = (new PricingSyncDiff)->plan($current, $entries, $threshold);

        $applied = [];

        foreach ([...$plan['inserts'], ...$plan['updates']] as $change) {
            $this->insertAiModelRate->handle(
                provider: $change['provider'],
                model: $change['model'],
                inputRate: $change['input_rate'],
                outputRate: $change['output_rate'],
                cachedInputRate: $change['cached_input_rate'],
                displayName: $change['display_name'],
            );

            $applied[] = $change['provider'].':'.$change['model']
                .' '.$change['input_rate'].'/'.$change['output_rate'];
        }

        $blocked = array_map(
            fn (array $entry): string => $entry['provider'].':'.$entry['model'].' — '.$entry['reason'],
            $plan['blocked'],
        );

        if ($blocked !== []) {
            Log::warning('Pricing sync held back '.count($blocked).' rate change(s) over the jump guard.', [
                'version' => $version,
                'blocked' => $blocked,
            ]);

            $this->notifyAdmins(new PricingSyncAlert(blocked: $blocked));
        }

        $this->recordAudit->handle(
            actorType: AuditActorType::System,
            action: AuditAction::AiPricingSync,
            newValues: [
                'version' => $version,
                'applied' => $applied,
                'blocked' => $blocked,
            ],
        );

        return new PricingSyncOutcome(
            applied: $applied,
            blocked: $blocked,
            version: $version,
        );
    }

    /**
     * @param  mixed  $raw
     * @return PriceEntry|null
     */
    private function normalise($raw): ?array
    {
        if (! is_array($raw)
            || ! isset($raw['provider'], $raw['model'], $raw['input_rate'], $raw['output_rate'])
            || ! is_string($raw['provider']) || ! is_string($raw['model'])
            || ! in_array($raw['provider'], AiProvider::values(), true)) {
            return null;
        }

        foreach (['input_rate', 'output_rate', 'cached_input_rate'] as $field) {
            $value = $raw[$field] ?? null;

            if ($value === null) {
                continue;
            }

            if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
                return null;
            }

            $value = is_string($value) ? $value : (string) $value;

            if (! is_numeric($value) || bccomp(NumericString::of($value), '0', 8) < 0) {
                return null;
            }
        }

        return [
            'provider' => $raw['provider'],
            'model' => $raw['model'],
            'display_name' => isset($raw['display_name']) && is_string($raw['display_name'])
                ? $raw['display_name']
                : null,
            'input_rate' => NumericString::of((string) $raw['input_rate']),
            'output_rate' => NumericString::of((string) $raw['output_rate']),
            'cached_input_rate' => isset($raw['cached_input_rate'])
                ? NumericString::of((string) $raw['cached_input_rate'])
                : null,
        ];
    }

    private function fail(string $reason): PricingSyncOutcome
    {
        Log::error('Pricing sync failed: '.$reason);

        $this->notifyAdmins(new PricingSyncAlert(failure: $reason));

        $this->recordAudit->handle(
            actorType: AuditActorType::System,
            action: AuditAction::AiPricingSync,
            newValues: ['failure' => $reason],
        );

        return new PricingSyncOutcome(failed: true, failure: $reason);
    }

    private function notifyAdmins(PricingSyncAlert $alert): void
    {
        User::query()
            ->where('role', UserRole::Admin->value)
            ->get()
            ->each(function (User $admin) use ($alert): void {
                $admin->notify($alert);
            });
    }
}
