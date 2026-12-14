<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One AI answer, with what it cost and what is left.
 *
 * The learner is shown credits rather than the money split, so every paid answer
 * carries its own keys, the `credits_used` the call drew, and the balance to show
 * afterwards. Locking and unlocking cost nothing, so they answer with their own
 * small payload instead of this one.
 */
final class AiCallResource extends JsonResource
{
    /**
     * @param  array{credits_used: string, ...}  $answer
     */
    public function __construct(array $answer, private readonly string $balance)
    {
        parent::__construct($answer);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $answer */
        $answer = $this->resource;

        return [
            ...$answer,
            'balance' => $this->balance,
        ];
    }
}
