<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The status an admin may narrow the subscribers directory to.
 *
 * "Current" is the default view — everyone holding premium access right now —
 * and "all" is every account with subscription or trial history. Like the
 * account list filter, an unknown value falls back to the default so a stale
 * bookmark still opens.
 */
enum SubscriberStatusFilter: string
{
    case Current = 'current';

    case Trial = 'trial';

    case Active = 'active';

    case PastDue = 'past_due';

    case Grace = 'grace';

    case Ended = 'ended';

    case All = 'all';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::Current;
    }

    public function label(): string
    {
        return match ($this) {
            self::Current => 'Current subscribers',
            self::Trial => 'Trial',
            self::Active => 'Active',
            self::PastDue => 'Past due',
            self::Grace => 'Canceled (grace)',
            self::Ended => 'Ended',
            self::All => 'All history',
        };
    }

    /**
     * The choices the directory's status control offers.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $filter): array => ['value' => $filter->value, 'label' => $filter->label()],
            self::cases(),
        );
    }
}
