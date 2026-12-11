<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The Premium plans a learner can subscribe to.
 *
 * The stored value is the plan slug used in URLs, policies and the local
 * `pending_plan` mirror. Prices, credits and Stripe price IDs are read from
 * config/billing.php so the catalogue can be tuned without a code change.
 */
enum Plan: string
{
    case Starter = 'starter';

    case Plus = 'plus';

    case Pro = 'pro';

    /** The name shown to the learner, falling back to the slug. */
    public function label(): string
    {
        $label = config('billing.plans.'.$this->value.'.label');

        return is_string($label) && $label !== '' ? $label : ucfirst($this->value);
    }

    /** The monthly price in integer cents. */
    public function priceCents(): int
    {
        return (int) config('billing.plans.'.$this->value.'.price_cents');
    }

    /** The monthly price as it is shown to the learner, e.g. "$12.00". */
    public function formattedPrice(): string
    {
        $cents = $this->priceCents();

        return '$'.intdiv($cents, 100).'.'.str_pad(
            (string) ($cents % 100),
            2,
            '0',
            STR_PAD_LEFT,
        );
    }

    /** How many credits the plan grants each billing period. */
    public function credits(): int
    {
        return (int) config('billing.plans.'.$this->value.'.credits');
    }

    /** What one credit is worth in dollars, kept as a decimal string. */
    public function creditValue(): string
    {
        return (string) config('billing.plans.'.$this->value.'.credit_value');
    }

    /** The Stripe price this plan maps to, or null until it is configured. */
    public function stripePriceId(): ?string
    {
        $priceId = config('billing.plans.'.$this->value.'.stripe_price_id');

        return is_string($priceId) && $priceId !== '' ? $priceId : null;
    }

    /** Whether checkout can be offered for this plan. */
    public function isConfigured(): bool
    {
        return $this->stripePriceId() !== null;
    }

    /** The plan a Stripe price belongs to, or null for an unknown price. */
    public static function fromStripePriceId(?string $priceId): ?self
    {
        if ($priceId === null || $priceId === '') {
            return null;
        }

        foreach (self::cases() as $plan) {
            if ($plan->stripePriceId() === $priceId) {
                return $plan;
            }
        }

        return null;
    }

    /** Whether moving from $current to this plan costs more each month. */
    public function isUpgradeFrom(self $current): bool
    {
        return $this->priceCents() > $current->priceCents();
    }

    /**
     * The stored slugs, for validation rules and payloads.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $plan): string => $plan->value, self::cases());
    }
}
