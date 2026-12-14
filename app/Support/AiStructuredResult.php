<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What one metered structured AI call gave back.
 *
 * The data is the provider's answer as an array, unvalidated: the feature that
 * asked for the shape is the one that knows what to do when the provider
 * wandered from it. The money fields are the gateway's record of the call.
 */
final readonly class AiStructuredResult
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public array $data,
        public int $inputTokens,
        public int $outputTokens,
        public string $creditsUsed,
        public int $usageId,
    ) {}
}
