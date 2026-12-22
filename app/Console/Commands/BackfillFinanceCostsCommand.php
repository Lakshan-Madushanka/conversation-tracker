<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Finance\BackfillFinanceCosts;
use App\Models\DailyFinancial;
use App\Models\Usage;
use Carbon\CarbonImmutable;
use Carbon\Month;
use Carbon\WeekDay;
use DateTimeInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('finance:backfill-costs {--from= : First closed date, Y-m-d} {--to= : Last closed date, Y-m-d} {--apply : Write the proposed costs} {--allow-decrease : Apply reviewed decreases}')]
#[Description('Preview or repair historical AI cost statements from retained usage.')]
final class BackfillFinanceCostsCommand extends Command
{
    public function handle(BackfillFinanceCosts $backfill): int
    {
        $from = $this->option('from');
        $to = $this->option('to');

        try {
            $start = is_string($from) ? CarbonImmutable::parse($from)->startOfDay() : null;
            $end = is_string($to) ? CarbonImmutable::parse($to)->startOfDay() : null;
        } catch (Throwable) {
            $start = $end = null;
        }

        if ($start === null || $end === null || $start->toDateString() !== $from
            || $end->toDateString() !== $to || $start->gt($end) || $end->gte(CarbonImmutable::today())) {
            $this->error('Provide an inclusive range of closed dates using YYYY-MM-DD.');

            return self::FAILURE;
        }

        $dates = DailyFinancial::query()->betweenDates($start, $end)->distinct()->pluck('date')
            ->map(fn (DateTimeInterface|WeekDay|Month|string|int|float|null $date): string => CarbonImmutable::parse($date)->toDateString())
            ->merge(Usage::query()->whereBetween('created_at', [$start, $end->endOfDay()])
                ->selectRaw('date(created_at) as day')->distinct()->pluck('day'))
            ->unique()->sort()->values();

        $review = false;

        foreach ($dates as $date) {
            $result = $backfill->handle(CarbonImmutable::parse($date), (bool) $this->option('apply'), (bool) $this->option('allow-decrease'));
            $this->line("{$date} {$result['status']}: {$result['before']} → {$result['after']} cents");
            $review = $review || in_array($result['status'], ['missing source', 'review decrease'], true);
        }

        return $review ? self::FAILURE : self::SUCCESS;
    }
}
