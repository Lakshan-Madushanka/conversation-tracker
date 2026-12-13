<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

/**
 * The single agent shape the AiGateway prompts, so every paid call is one
 * failable, fakeable class while the provider and model stay the gateway's
 * choice from the priced ai_models row.
 *
 * The SDK reads maxTokens() off the agent, which is how the per-call token
 * bound reaches the provider request.
 */
final class MeteredAgent implements Agent
{
    use Promptable;

    public function __construct(
        private readonly string $agentInstructions,
        private readonly ?int $tokenLimit = null,
        private readonly ?float $temperature = null,
    ) {}

    public function instructions(): string
    {
        return $this->agentInstructions;
    }

    /** The hard bound on generated tokens for this call. */
    public function maxTokens(): ?int
    {
        return $this->tokenLimit;
    }

    /** The feature's configured sampling, when the admin set one. */
    public function temperature(): ?float
    {
        return $this->temperature;
    }
}
