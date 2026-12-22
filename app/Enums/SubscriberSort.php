<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The order the subscribers directory shows its rows in.
 *
 * Each sort has a stable tiebreaker on the account id so a page never
 * reshuffles between visits.
 */
enum SubscriberSort: string
{
    case Newest = 'newest';

    case Oldest = 'oldest';

    case IncomeHigh = 'income_high';

    case IncomeLow = 'income_low';

    case OutcomeHigh = 'outcome_high';

    case OutcomeLow = 'outcome_low';

    case EndingSoon = 'ending_soon';

    case RecentAi = 'recent_ai';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::Newest;
    }

    public function label(): string
    {
        return match ($this) {
            self::Newest => 'Newest subscribers',
            self::Oldest => 'Longest subscribers',
            self::IncomeHigh => 'Highest net income',
            self::IncomeLow => 'Lowest net income',
            self::OutcomeHigh => 'Highest outcome',
            self::OutcomeLow => 'Lowest outcome',
            self::EndingSoon => 'Ending soon',
            self::RecentAi => 'Recently used AI',
        };
    }

    /**
     * The choices the directory's sort control offers.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $sort): array => ['value' => $sort->value, 'label' => $sort->label()],
            self::cases(),
        );
    }
}
