<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Ai\Agents\MeteredAgent;
use Throwable;

/**
 * Checks that a provider and model can be reached and return a text response.
 */
final readonly class TestAiModelConnection
{
    /**
     * @return array{ok: bool, message: string}
     */
    public function handle(string $provider, string $model): array
    {
        try {
            $response = MeteredAgent::make(
                agentInstructions: 'Reply with a single word: ok.',
                tokenLimit: 16,
            )->prompt('Reply with ok.', provider: $provider, model: $model);
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'message' => $this->failureMessage($exception),
            ];
        }

        if (trim($response->text) === '') {
            return [
                'ok' => false,
                'message' => 'The model connected, but returned an empty response.',
            ];
        }

        return [
            'ok' => true,
            'message' => 'Connection successful. The model responded.',
        ];
    }

    private function failureMessage(Throwable $exception): string
    {
        $detail = trim($exception->getMessage());

        if ($detail === '') {
            return 'The model connection test failed. Check the provider API key, model ID, and network connectivity.';
        }

        if (mb_strlen($detail) > 240) {
            $detail = mb_substr($detail, 0, 237).'...';
        }

        return 'The model connection test failed: '.$detail;
    }
}
