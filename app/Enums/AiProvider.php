<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The AI providers the metered gateway can call through the Laravel AI SDK.
 *
 * The stored value is the provider name the SDK and the ai_models rows use,
 * so the wording shown in the interface never leaks into the database.
 */
enum AiProvider: string
{
    case Openai = 'openai';

    case Gemini = 'gemini';

    /** The word shown to an admin. */
    public function label(): string
    {
        return match ($this) {
            self::Openai => 'OpenAI',
            self::Gemini => 'Gemini',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $provider): string => $provider->value, self::cases());
    }
}
