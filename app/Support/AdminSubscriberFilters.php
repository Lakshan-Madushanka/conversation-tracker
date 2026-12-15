<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\SubscriberDuration;
use App\Enums\SubscriberPeriod;
use App\Enums\SubscriberSort;
use App\Enums\SubscriberStatusFilter;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The search and filters chosen on the subscribers directory, normalised once
 * so the query, the page props and the address agree about what was
 * understood.
 *
 * Like the account list, a value the server does not understand is ignored
 * rather than rejected, so a stale bookmark still opens the directory. The
 * date range is the intersection of the chosen period preset and any explicit
 * from/to the admin typed; an inverted pair is swapped instead of refused.
 */
final readonly class AdminSubscriberFilters
{
    /** The plan filter value that means "trial-only or an unknown price". */
    public const string NO_PLAN = 'none';

    private function __construct(
        private string $search,
        private SubscriberStatusFilter $status,
        private ?string $plan,
        private SubscriberPeriod $period,
        private ?CarbonImmutable $from,
        private ?CarbonImmutable $to,
        private SubscriberDuration $duration,
        private bool $hasIncome,
        private bool $netNegative,
        private bool $hasRefund,
        private SubscriberSort $sort,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $from = self::readDate($input['from'] ?? null);
        $to = self::readDate($input['to'] ?? null);

        if ($from instanceof CarbonImmutable && $to instanceof CarbonImmutable && $from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $period = SubscriberPeriod::fromQuery(
            is_string($input['period'] ?? null) ? $input['period'] : null,
        );

        if ($period === SubscriberPeriod::All && ($from instanceof CarbonImmutable || $to instanceof CarbonImmutable)) {
            $period = SubscriberPeriod::Custom;
        }

        return new self(
            self::readSearch($input['q'] ?? null),
            SubscriberStatusFilter::fromQuery(
                is_string($input['status'] ?? null) ? $input['status'] : null,
            ),
            self::readPlan($input['plan'] ?? null),
            $period,
            $from,
            $to,
            SubscriberDuration::fromQuery(
                is_string($input['duration'] ?? null) ? $input['duration'] : null,
            ),
            self::readFlag($input['has_income'] ?? null),
            self::readFlag($input['net_negative'] ?? null),
            self::readFlag($input['has_refund'] ?? null),
            SubscriberSort::fromQuery(
                is_string($input['sort'] ?? null) ? $input['sort'] : null,
            ),
        );
    }

    public function search(): string
    {
        return $this->search;
    }

    public function hasSearch(): bool
    {
        return $this->search !== '';
    }

    public function status(): SubscriberStatusFilter
    {
        return $this->status;
    }

    /** The plan slug the list is narrowed to, self::NO_PLAN, or null. */
    public function plan(): ?string
    {
        return $this->plan;
    }

    public function period(): SubscriberPeriod
    {
        return $this->period;
    }

    /**
     * The date bounds the list filters on, after folding in the preset.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    public function range(CarbonImmutable $now): array
    {
        [$presetFrom, $presetTo] = $this->period->window($now) ?? [null, null];

        return [
            $presetFrom instanceof CarbonImmutable ? $presetFrom : $this->from,
            $presetTo instanceof CarbonImmutable ? $presetTo : $this->to,
        ];
    }

    public function duration(): SubscriberDuration
    {
        return $this->duration;
    }

    public function hasIncome(): bool
    {
        return $this->hasIncome;
    }

    public function netNegative(): bool
    {
        return $this->netNegative;
    }

    public function hasRefund(): bool
    {
        return $this->hasRefund;
    }

    public function sort(): SubscriberSort
    {
        return $this->sort;
    }

    /** Whether anything narrows the list beyond the default view. */
    public function isNarrowed(): bool
    {
        return $this->hasSearch()
            || $this->status !== SubscriberStatusFilter::Current
            || $this->plan !== null
            || $this->period !== SubscriberPeriod::All
            || $this->from instanceof CarbonImmutable
            || $this->to instanceof CarbonImmutable
            || $this->duration !== SubscriberDuration::Any
            || $this->hasIncome
            || $this->netNegative
            || $this->hasRefund
            || $this->sort !== SubscriberSort::Newest;
    }

    /**
     * The state the browser works with, so the page and the address never
     * disagree about what the server understood.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'q' => $this->search,
            'status' => $this->status->value,
            'plan' => $this->plan,
            'period' => $this->period->value,
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'duration' => $this->duration->value,
            'has_income' => $this->hasIncome,
            'net_negative' => $this->netNegative,
            'has_refund' => $this->hasRefund,
            'sort' => $this->sort->value,
        ];
    }

    private static function readSearch(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $search = trim((string) preg_replace('/\s+/u', ' ', $value));

        return mb_substr($search, 0, SearchText::MAX_LENGTH);
    }

    private static function readPlan(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return $value === self::NO_PLAN
            ? self::NO_PLAN
            : (preg_match('/^[a-z0-9][a-z0-9\-]{0,31}$/', $value) === 1 ? $value : null);
    }

    private static function readDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private static function readFlag(mixed $value): bool
    {
        return in_array($value, ['1', 'true', true], true);
    }
}
