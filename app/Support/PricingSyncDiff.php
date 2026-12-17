<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The pure comparison behind the daily pricing sync.
 *
 * Given the newest priced row per pair and the entries from provider
 * catalogs, it decides what would change: brand-new pairs, rate changes
 * small enough to apply, and jumps over the threshold that must wait for an
 * admin. It reads nothing and writes nothing, so it is unit-tested on its own.
 *
 * @phpstan-type PricedPair array{input_rate: numeric-string, output_rate: numeric-string, cached_input_rate: numeric-string|null}
 * @phpstan-type PriceEntry array{provider: string, model: string, display_name: string|null, input_rate: numeric-string, output_rate: numeric-string, cached_input_rate: numeric-string|null}
 * @phpstan-type BlockedEntry array{provider: string, model: string, display_name: string|null, input_rate: numeric-string, output_rate: numeric-string, cached_input_rate: numeric-string|null, reason: string}
 */
final readonly class PricingSyncDiff
{
    /**
     * @param  array<string, PricedPair>  $current  the newest active row per pair key
     * @param  list<PriceEntry>  $entries
     * @return array{inserts: list<PriceEntry>, updates: list<PriceEntry>, blocked: list<BlockedEntry>}
     */
    public function plan(array $current, array $entries, string $jumpThreshold): array
    {
        $inserts = [];
        $updates = [];
        $blocked = [];

        foreach ($entries as $entry) {
            $key = $entry['provider'].':'.$entry['model'];
            $priced = $current[$key] ?? null;

            if ($priced === null) {
                $inserts[] = $entry;

                continue;
            }

            if ($this->sameRate($priced['input_rate'], $entry['input_rate'])
                && $this->sameRate($priced['output_rate'], $entry['output_rate'])
                && $this->sameRate($priced['cached_input_rate'], $entry['cached_input_rate'])) {
                continue;
            }

            $reason = $this->jumpReason($priced, $entry, $jumpThreshold);

            if ($reason !== null) {
                $blocked[] = $entry + ['reason' => $reason];

                continue;
            }

            $updates[] = $entry;
        }

        return ['inserts' => $inserts, 'updates' => $updates, 'blocked' => $blocked];
    }

    private function sameRate(?string $current, ?string $new): bool
    {
        if ($current === null || $new === null) {
            return $current === $new;
        }

        return bccomp(NumericString::of($current), NumericString::of($new), 8) === 0;
    }

    /**
     * Why a change is too large to apply unattended, or null when it is fine.
     *
     * @param  PricedPair  $priced
     * @param  PriceEntry  $entry
     */
    private function jumpReason(array $priced, array $entry, string $jumpThreshold): ?string
    {
        foreach (['input_rate', 'output_rate'] as $field) {
            $reason = $this->rateJumpReason(
                field: $field,
                old: $priced[$field],
                new: $entry[$field],
                jumpThreshold: $jumpThreshold,
            );

            if ($reason !== null) {
                return $reason;
            }
        }

        if ($priced['cached_input_rate'] !== null || $entry['cached_input_rate'] !== null) {
            return $this->rateJumpReason(
                field: 'cached_input_rate',
                old: $priced['cached_input_rate'] ?? $priced['input_rate'],
                new: $entry['cached_input_rate'] ?? $entry['input_rate'],
                jumpThreshold: $jumpThreshold,
            );
        }

        return null;
    }

    private function rateJumpReason(
        string $field,
        string $old,
        string $new,
        string $jumpThreshold,
    ): ?string {
        $old = NumericString::of($old);
        $new = NumericString::of($new);

        if (bccomp($old, '0', 8) === 0) {
            if (bccomp($new, '0', 8) !== 0) {
                return "The {$field} rises from zero, which no threshold can bound.";
            }

            return null;
        }

        $delta = bcsub($new, $old, 8);
        $absolute = bccomp($delta, '0', 8) < 0 ? bcmul($delta, '-1', 8) : $delta;
        $relative = bcdiv(NumericString::of($absolute), $old, 8);

        if (bccomp($relative, NumericString::of($jumpThreshold), 8) > 0) {
            $guard = rtrim(rtrim(bcmul(NumericString::of($jumpThreshold), '100', 2), '0'), '.');

            return "The {$field} moves by more than the {$guard}% guard.";
        }

        return null;
    }
}
