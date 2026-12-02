<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The learner's on-or-off choice for automatic daily backups.
 *
 * The choice is required: a request that names neither state must not be
 * guessed at, because a silent switch-on would start storing copies the learner
 * did not ask for. HTML forms send `1` or `0`, and Inertia sends a boolean, so
 * both are accepted as the same two states.
 */
final class UpdateBackupScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function enabled(): bool
    {
        return $this->boolean('enabled');
    }
}
