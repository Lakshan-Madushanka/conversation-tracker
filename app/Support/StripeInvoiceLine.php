<?php

declare(strict_types=1);

namespace App\Support;

final readonly class StripeInvoiceLine
{
    /** @param array<string, mixed> $line */
    public static function priceId(array $line): ?string
    {
        $legacyPrice = is_array($line['price'] ?? null) ? $line['price'] : [];
        $legacyPriceId = $legacyPrice['id'] ?? null;

        if (is_string($legacyPriceId) && $legacyPriceId !== '') {
            return $legacyPriceId;
        }

        $pricing = is_array($line['pricing'] ?? null) ? $line['pricing'] : [];
        $priceDetails = is_array($pricing['price_details'] ?? null) ? $pricing['price_details'] : [];
        $priceId = $priceDetails['price'] ?? null;

        if (is_array($priceId)) {
            $priceId = $priceId['id'] ?? null;
        }

        return is_string($priceId) && $priceId !== '' ? $priceId : null;
    }

    /** @param array<string, mixed> $line */
    public static function isProration(array $line): bool
    {
        $legacyProration = $line['proration'] ?? null;

        if (is_bool($legacyProration)) {
            return $legacyProration;
        }

        $parent = is_array($line['parent'] ?? null) ? $line['parent'] : [];
        $subscriptionItemDetails = is_array($parent['subscription_item_details'] ?? null)
            ? $parent['subscription_item_details']
            : [];

        return ($subscriptionItemDetails['proration'] ?? false) === true;
    }
}
