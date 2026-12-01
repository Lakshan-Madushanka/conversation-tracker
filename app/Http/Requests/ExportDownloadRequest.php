<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ExportScope;
use Illuminate\Foundation\Http\FormRequest;

/**
 * How much of the learner's saving one download covers.
 *
 * The scope is required rather than defaulted. A learner who pressed "All my
 * data" and quietly received a sessions-only file has no way to notice it from
 * a spreadsheet, so a request that does not name a scope the app understands is
 * refused instead of guessed at.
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
        ];
    }

    public function scope(): ExportScope
    {
        return ExportScope::from((string) $this->validated('scope'));
    }
}
