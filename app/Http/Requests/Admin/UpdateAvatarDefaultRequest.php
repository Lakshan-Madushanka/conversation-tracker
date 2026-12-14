<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AvatarStyle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The installation's default avatar style. Only the shipped styles can be
 * chosen; the admin gate itself is the route's middleware.
 */
final class UpdateAvatarDefaultRequest extends FormRequest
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
