<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/**
 * The shaped twin of MeteredAgent for the calls that must answer as JSON.
 *
 * AI Mode needs lists it can act on rather than prose, so the schema travels
 * with the agent and the SDK asks the provider for structured output. The
 * gateway stays the only caller, so these calls are metered exactly like the
 * plain-text ones.
 */
final class MeteredStructuredAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  Closure(JsonSchema): array<string, Type>  $schema
     */
    public function __construct(
        private readonly string $agentInstructions,
        private readonly Closure $schema,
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

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return ($this->schema)($schema);
    }
}
