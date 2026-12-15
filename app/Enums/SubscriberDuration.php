<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * How long ago a subscriber started, as the directory filters on it.
 *
 * The buckets measure from the account's first subscription — its trial start
 * when it never subscribed — to now.
 */
enum SubscriberDuration: string
{
    case Any = 'any';

    case UnderOneMonth = 'lt1m';

    case OneToThreeMonths = '1to3m';

    case ThreeToSixMonths = '3to6m';

    case SixToTwelveMonths = '6to12m';

    case OverOneYear = 'gt12m';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::Any;
    }

    /**
     * The subscribed-moments this bucket accepts, as [floor, ceiling] pairs
     * counted back from now. A null bound means open.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    public function bounds(CarbonImmutable $now): array
    {
        return match ($this) {
            self::UnderOneMonth => [$now->subMonth(), null],
            self::OneToThreeMonths => [$now->subMonths(3), $now->subMonth()],
            self::ThreeToSixMonths => [$now->subMonths(6), $now->subMonths(3)],
            self::SixToTwelveMonths => [$now->subMonths(12), $now->subMonths(6)],
            self::OverOneYear => [null, $now->subMonths(12)],
            self::Any => [null, null],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Any => 'Any duration',
            self::UnderOneMonth => 'Under 1 month',
            self::OneToThreeMonths => '1–3 months',
            self::ThreeToSixMonths => '3–6 months',
            self::SixToTwelveMonths => '6–12 months',
            self::OverOneYear => 'Over 1 year',
        };
    }

    /**
     * The choices the directory's duration control offers.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $duration): array => ['value' => $duration->value, 'label' => $duration->label()],
            self::cases(),
        );
    }
}
