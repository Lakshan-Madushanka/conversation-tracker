<?php

declare(strict_types=1);

namespace App\Queries;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class AiProviderModels
{
    /**
     * @return list<array{
     *     id: string,
     *     name: string,
     *     input_rate: string|null,
     *     output_rate: string|null,
     *     cached_input_rate: string|null,
     *     max_tokens: int|null
     * }>|null
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws UnexpectedValueException
     */
    public function all(string $provider): ?array
    {
        $catalogProvider = $this->catalogProvider($provider);

        if ($catalogProvider === null) {
            return null;
        }

        $response = Http::connectTimeout(3)
            ->timeout(8)
            ->get('https://models.dev/experimental/v2.0/providers/'.$catalogProvider.'.json');

        if ($response->notFound()) {
            return null;
        }

        $payload = $response->throw()->json();

        if (! is_array($payload) || ! is_array($payload['models'] ?? null)) {
            throw new UnexpectedValueException('The provider model catalog has an unexpected format.');
        }

        $models = [];

        foreach ($payload['models'] as $model) {
            if (! is_array($model)) {
                continue;
            }

            $modalities = $model['modalities'] ?? null;

            if (
                ! is_array($modalities)
                || ! is_array($modalities['input'] ?? null)
                || ! is_array($modalities['output'] ?? null)
                || ! in_array('text', $modalities['input'], true)
                || ! in_array('text', $modalities['output'], true)
            ) {
                continue;
            }

            $id = $model['id'] ?? null;

            if (! is_string($id) || $id === '') {
                continue;
            }

            $modelCost = $model['cost'] ?? null;
            $cost = is_array($modelCost) ? ($modelCost['text'] ?? null) : null;
            $input = is_array($cost) ? ($cost['input'] ?? null) : null;
            $output = is_array($cost) ? ($cost['output'] ?? null) : null;
            $inputCache = is_array($input) ? ($input['cache'] ?? null) : null;
            $limit = $model['limit'] ?? null;
            $contextLimit = is_array($limit) ? ($limit['context'] ?? null) : null;

            $models[] = [
                'id' => $id,
                'name' => is_string($model['name'] ?? null) ? $model['name'] : $id,
                'input_rate' => is_array($input) ? $this->numericString($input['price'] ?? null) : null,
                'output_rate' => is_array($output) ? $this->numericString($output['price'] ?? null) : null,
                'cached_input_rate' => is_array($inputCache)
                    ? $this->numericString($inputCache['read'] ?? null)
                    : null,
                'max_tokens' => is_numeric($contextLimit) ? (int) $contextLimit : null,
            ];
        }

        return $models;
    }

    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     input_rate: string|null,
     *     output_rate: string|null,
     *     cached_input_rate: string|null,
     *     max_tokens: int|null
     * }|null
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws UnexpectedValueException
     */
    public function find(string $provider, string $modelId): ?array
    {
        foreach ($this->all($provider) ?? [] as $model) {
            if ($model['id'] === $modelId) {
                return $model;
            }
        }

        return null;
    }

    private function catalogProvider(string $provider): ?string
    {
        $providers = config('ai.providers');

        if (! is_array($providers)) {
            return null;
        }

        foreach ($providers as $name => $settings) {
            if (! is_array($settings)) {
                continue;
            }

            if ((string) $name !== $provider && ! $this->containsProviderValue($settings, $provider)) {
                continue;
            }

            $driver = is_string($settings['driver'] ?? null) ? $settings['driver'] : (string) $name;

            // models.dev publishes Gemini's catalog under its Google provider ID.
            return $driver === 'gemini' ? 'google' : (string) $name;
        }

        return null;
    }

    /**
     * @param  array<mixed>  $settings
     */
    private function containsProviderValue(array $settings, string $provider): bool
    {
        foreach ($settings as $value) {
            if (is_array($value) && $this->containsProviderValue($value, $provider)) {
                return true;
            }

            if (is_string($value) && $value === $provider) {
                return true;
            }
        }

        return false;
    }

    private function numericString(mixed $value): ?string
    {
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 9999) {
            return null;
        }

        return (string) $value;
    }
}
