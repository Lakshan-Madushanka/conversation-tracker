<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ExportScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * How much of the learner's saving one download covers, and whether a
 * collection should reach past the sessions the Collections tab shows.
 *
 * The scope is required rather than defaulted. A learner who pressed "All my
 * data" and quietly received a sessions-only file has no way to notice it from
 * a spreadsheet, so a request that does not name a scope the app understands is
 * refused instead of guessed at.
 *
 * The session-state options belong to the four collection scopes only. The
 * wider exports already carry every session, so asking for them there is
 * refused rather than silently ignored.
 */
final class ExportDownloadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'scope' => ['required', 'string', 'in:'.implode(',', ExportScope::values())],
            'include_unfinished' => ['sometimes', 'boolean'],
            'include_archived' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['scope', 'include_unfinished', 'include_archived'])) {
                    return;
                }

                $scope = ExportScope::tryFrom((string) $this->input('scope'));

                if (! $scope instanceof ExportScope || $scope->supportsSessionStateOptions()) {
                    return;
                }

                foreach (['include_unfinished', 'include_archived'] as $field) {
                    if ($this->boolean($field)) {
                        $validator->errors()->add($field, 'The chosen export already includes every session.');
                    }
                }
            },
        ];
    }

    public function scope(): ExportScope
    {
        return ExportScope::from((string) $this->validated('scope'));
    }

    public function includeUnfinished(): bool
    {
        return $this->boolean('include_unfinished');
    }

    public function includeArchived(): bool
    {
        return $this->boolean('include_archived');
    }
}
