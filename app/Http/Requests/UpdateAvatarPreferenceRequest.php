<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AvatarStyle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The learner's own avatar choice. Limited to the styles the app ships a model
 * for, so a request can never store an avatar no screen can draw.
 */
final class UpdateAvatarPreferenceRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'style' => ['required', Rule::enum(AvatarStyle::class)],
        ];
    }

    public function style(): AvatarStyle
    {
        return AvatarStyle::from((string) $this->input('style'));
    }
}
