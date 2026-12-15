<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * The date presets the subscribers directory narrows the subscribed-date
 * filter — and the period income figures — to.
 *
 * A custom range arrives as explicit from/to dates on the filters; the preset
 * is kept alongside them so the page can highlight what was chosen.
 */
enum SubscriberPeriod: string
{
    case All = 'all';

    case Week = 'week';

    case Month = 'month';

    case Quarter = 'quarter';

    case Year = 'year';

    case Last30 = 'last30';

    case Last90 = 'last90';

    case Custom = 'custom';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::All;
    }

    /** The window this preset opens on, or null when it places no bound.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function window(CarbonImmutable $now): ?array
    {
        return match ($this) {
            self::Week => [$now->startOfWeek(), $now],
            self::Month => [$now->startOfMonth(), $now],
            self::Quarter => [$now->startOfQuarter(), $now],
            self::Year => [$now->startOfYear(), $now],
            self::Last30 => [$now->subDays(30)->startOfDay(), $now],
            self::Last90 => [$now->subDays(90)->startOfDay(), $now],
            self::Custom => null,
            self::All => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::All => 'Any time',
            self::Week => 'This week',
            self::Month => 'This month',
            self::Quarter => 'This quarter',
            self::Year => 'This year',
            self::Last30 => 'Last 30 days',
            self::Last90 => 'Last 90 days',
            self::Custom => 'Custom range',
        };
    }

    /**
     * The presets the directory's period control offers.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $period): array => ['value' => $period->value, 'label' => $period->label()],
            self::cases(),
        );
    }
}
