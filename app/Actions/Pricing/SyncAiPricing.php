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
use App\Queries\AiProviderModels;
use App\Support\NumericString;
use App\Support\PricingSyncDiff;
use App\Support\PricingSyncOutcome;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * The daily pricing reconciliation behind ai:sync-pricing.
 *
 * The run reads published model rates from models.dev, inserts a new rate row
 * only when a rate actually changed, never edits an old row, never resurrects
 * a pair an admin retired, and holds back any jump over the configured guard
 * for an admin to apply by hand. A failed or blocked run logs, notifies the
 * admins, and leaves every current rate untouched.
 *
 * @phpstan-type PriceEntry array{provider: string, model: string, display_name: string|null, input_rate: numeric-string, output_rate: numeric-string, cached_input_rate: numeric-string|null}
 */
final readonly class SyncAiPricing
{
    private const string SOURCE_VERSION = 'models.dev/experimental/v2.0';

    public function __construct(
        private InsertAiModelRate $insertAiModelRate,
        private RecordAudit $recordAudit,
        private AiProviderModels $providerModels,
    ) {}

    public function handle(): PricingSyncOutcome
    {
        $threshold = (string) config('billing.pricing_sync.jump_threshold');
        $version = self::SOURCE_VERSION;
        $entries = [];

        foreach (AiProvider::cases() as $provider) {
            try {
                $models = $this->providerModels->all($provider->value);
            } catch (ConnectionException|RequestException|UnexpectedValueException) {
                return $this->fail('The models.dev catalog for '.$provider->value.' could not be read.');
            }

            if ($models === null) {
                return $this->fail('The models.dev catalog for '.$provider->value.' was not found.');
            }

            foreach ($models as $model) {
                if ($model['input_rate'] === null || $model['output_rate'] === null) {
                    continue;
                }

                $entry = $this->normalise([
                    'provider' => $provider->value,
                    'model' => $model['id'],
                    'display_name' => $model['name'],
                    'input_rate' => $model['input_rate'],
                    'output_rate' => $model['output_rate'],
                    'cached_input_rate' => $model['cached_input_rate'],
                ]);

                if ($entry === null) {
                    return $this->fail('The models.dev catalog contains invalid model pricing, so nothing was applied.');
                }

                $entries[] = $entry;
            }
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
                    'cached_input_rate' => $row->cached_input_rate === null
                        ? null
                        : NumericString::of($row->cached_input_rate),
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
     * @param  array{
     *     provider: string,
     *     model: string,
     *     display_name: string,
     *     input_rate: string,
     *     output_rate: string,
     *     cached_input_rate: string|null
     * }  $raw
     * @return PriceEntry|null
     */
    private function normalise(array $raw): ?array
    {
        if (! in_array($raw['provider'], AiProvider::values(), true)) {
            return null;
        }

        foreach (['input_rate', 'output_rate', 'cached_input_rate'] as $field) {
            $value = $raw[$field];

            if ($value === null) {
                continue;
            }

            if (! is_numeric($value) || bccomp(NumericString::of($value), '0', 8) < 0) {
                return null;
            }
        }

        return [
            'provider' => $raw['provider'],
            'model' => $raw['model'],
            'display_name' => $raw['display_name'],
            'input_rate' => NumericString::of($raw['input_rate']),
            'output_rate' => NumericString::of($raw['output_rate']),
            'cached_input_rate' => $raw['cached_input_rate'] !== null
                ? NumericString::of($raw['cached_input_rate'])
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
