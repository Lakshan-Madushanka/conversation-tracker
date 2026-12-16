<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\NotificationVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The variant filter and page kept in the inbox address.
 *
 * A variant the app does not have is rejected rather than quietly dropped, so a
 * mistyped bookmark never reads as an inbox that has stopped filtering.
 */
final class ListNotificationsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'variant' => ['nullable', Rule::enum(NotificationVariant::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function variant(): ?NotificationVariant
    {
        $value = $this->validated('variant');

        return is_string($value) ? NotificationVariant::tryFrom($value) : null;
    }

    /** The page the address asks for, or the newest one. */
    public function pageNumber(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }
}
