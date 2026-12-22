<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\DailyFinancial;
use App\Queries\FinanceUsage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Repairs only the cost fields of a closed statement day. A decrease needs
 * review because deleted accounts may have removed the original usage rows.
 */
final readonly class BackfillFinanceCosts
{
    public function __construct(private FinanceUsage $usage) {}

    /** @return array{status: string, before: int, after: int} */
    public function handle(CarbonImmutable $day, bool $apply, bool $allowDecrease): array
    {
        $usage = $this->usage->forDay($day);
        $rows = DailyFinancial::query()->whereDate('date', $day->toDateString())
            ->whereNotNull('feature')->get()
            ->keyBy(fn (DailyFinancial $row): string => FinanceUsage::key($row->plan, $row->feature, $row->ai_model_id));

        $before = (int) $rows->sum('ai_cost_cents');
        $after = array_sum(array_column($usage, 'ai_cost_cents'));

        if ($usage === [] && $before > 0) {
            return ['status' => 'missing source', 'before' => $before, 'after' => $after];
        }

        if ($after < $before && ! $allowDecrease) {
            return ['status' => 'review decrease', 'before' => $before, 'after' => $after];
        }

        if (! $apply) {
            return ['status' => 'preview', 'before' => $before, 'after' => $after];
        }

        DB::transaction(function () use ($day, $usage, $rows): void {
            foreach ($rows as $key => $row) {
                $bucket = $usage[$key] ?? null;
                $row->update([
                    'ai_cost_cents' => $bucket['ai_cost_cents'] ?? 0,
                    'trial_ai_cost_cents' => $bucket['trial_ai_cost_cents'] ?? 0,
                    'platform_charge_cents' => $bucket['platform_charge_cents'] ?? 0,
                ]);
                unset($usage[$key]);
            }

            foreach ($usage as $bucket) {
                DailyFinancial::query()->create([
                    'date' => $day->toDateString(),
                    'plan' => $bucket['plan'],
                    'feature' => $bucket['feature'],
                    'ai_model_id' => $bucket['ai_model_id'],
                    'ai_cost_cents' => $bucket['ai_cost_cents'],
                    'trial_ai_cost_cents' => $bucket['trial_ai_cost_cents'],
                    'platform_charge_cents' => $bucket['platform_charge_cents'],
                ]);
            }
        });

        return ['status' => 'applied', 'before' => $before, 'after' => $after];
    }
}
