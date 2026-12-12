<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What one metered AI call produced: the answer, the tokens the provider
 * reported, and the credits the ledger actually drew.
 */
final readonly class AiCallResult
{
    public function __construct(
        public string $text,
        public int $inputTokens,
        public int $outputTokens,
        public string $creditsUsed,
        public int $usageId,
    ) {}
}
