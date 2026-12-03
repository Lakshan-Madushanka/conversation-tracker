<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SpeechRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The learner's voice and speed choice for read-aloud.
 *
 * The voice is optional because the device may be left to choose International
 * English. The speed is required and limited to the three offered values, so a
 * request can never store a rate the screens do not show.
 */
final class UpdateReadAloudPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'voice_id' => ['nullable', 'string', 'max:255'],
            'rate' => ['required', Rule::enum(SpeechRate::class)],
        ];
    }

    public function voiceId(): ?string
    {
        $voiceId = $this->input('voice_id');

        return is_string($voiceId) && $voiceId !== '' ? $voiceId : null;
    }

    public function rate(): SpeechRate
    {
        return SpeechRate::from((string) $this->input('rate'));
    }
}
