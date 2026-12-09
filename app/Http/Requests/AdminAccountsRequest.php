<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\AdminAccountFilters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The search, role, status and page kept in the admin list address.
 *
 * A value the server does not understand is ignored by the filters rather than
 * rejected here, so a stale bookmark still opens the list.
 */
final class AdminAccountsRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** Everything the admin has chosen, normalised in one place. */
    public function filters(): AdminAccountFilters
    {
        return AdminAccountFilters::fromArray([
            'q' => $this->query('q'),
            'role' => $this->query('role'),
            'status' => $this->query('status'),
        ]);
    }
}
