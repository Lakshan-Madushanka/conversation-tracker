<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The subscriber-visible part of an admin's plan edit.
 *
 * A plan-change notice has to say what moved in the words a learner reads and
 * stay silent about the fields that only arrange the catalogue. The two sides
 * are the snapshot taken before the save and the values being written, so the
 * comparison never re-reads a model that has already moved on.
 */
final readonly class PlanChangeDiff
{
    /**
     * @param  array{name: string, label: string|null, price_cents: int, credits: int, credit_value: string, description: string|null, features: list<string>}  $before
     * @param  array{name: string, label: string|null, price_cents: int, credits: int, credit_value: string, description: string|null, features: list<string>}  $after
     * @return list<string>|null one line per material change, or null when nothing a learner is told about moved
     */
    public static function lines(array $before, array $after): ?array
    {
        $lines = [];

        if ($before['name'] !== $after['name']) {
            $lines[] = 'Name: '.$before['name'].' → '.$after['name'];
        }

        $tagline = self::tagline($before['label'], $after['label']);

        if ($tagline !== null) {
            $lines[] = $tagline;
        }

        if ($before['price_cents'] !== $after['price_cents']) {
            $lines[] = 'Price: '.Money::price($before['price_cents'])
                .' → '.Money::price($after['price_cents']).' per month';
        }

        if ($before['credits'] !== $after['credits']) {
            $lines[] = 'Monthly credits: '.number_format($before['credits'])
                .' → '.number_format($after['credits']);
        }

        if (self::differs($before['credit_value'], $after['credit_value'])) {
            $lines[] = 'Cost per credit: '.self::perCredit($before['credit_value'])
                .' → '.self::perCredit($after['credit_value']);
        }

        if (self::filled($before['description']) !== self::filled($after['description'])) {
            $lines[] = 'Description updated';
        }

        foreach (self::benefitLines($before['features'], $after['features']) as $line) {
            $lines[] = $line;
        }

        return $lines === [] ? null : $lines;
    }

    /**
     * A tagline appearing, disappearing or being replaced.
     */
    private static function tagline(?string $before, ?string $after): ?string
    {
        $previous = self::filled($before);
        $next = self::filled($after);

        if ($previous === $next) {
            return null;
        }

        if ($previous === '') {
            return 'Tagline added: '.$next;
        }

        if ($next === '') {
            return 'Tagline removed';
        }

        return 'Tagline: '.$previous.' → '.$next;
    }

    /**
     * Benefits the plan gained or lost. Reordering alone is not a change, so
     * both sides are compared as sets of trimmed, non-empty texts.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<string>
     */
    private static function benefitLines(array $before, array $after): array
    {
        $previous = self::normalise($before);
        $next = self::normalise($after);
        $lines = [];

        foreach (array_diff($next, $previous) as $body) {
            $lines[] = 'Now included: '.$body;
        }

        foreach (array_diff($previous, $next) as $body) {
            $lines[] = 'No longer included: '.$body;
        }

        return $lines;
    }

    /**
     * @param  list<string>  $bodies
     * @return list<string>
     */
    private static function normalise(array $bodies): array
    {
        return array_values(array_filter(
            array_map(trim(...), $bodies),
            static fn (string $body): bool => $body !== '',
        ));
    }

    /** Whether two decimal strings name different amounts. */
    private static function differs(string $before, string $after): bool
    {
        return bccomp(NumericString::of($before), NumericString::of($after), 8) !== 0;
    }

    /** The per-credit cost in the dollars a learner reads. */
    private static function perCredit(string $value): string
    {
        return Money::price(Money::toCents(NumericString::of($value)));
    }

    /** The text with its outer spaces gone, so blank and absent read the same. */
    private static function filled(?string $value): string
    {
        return trim($value ?? '');
    }
}
