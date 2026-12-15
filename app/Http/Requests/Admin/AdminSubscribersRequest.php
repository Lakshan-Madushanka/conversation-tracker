<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\AdminSubscriberFilters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The search, status, plan, period, duration, triage and sort kept in the
 * subscribers directory address.
 *
 * Like the account list request, a value the server does not understand is
 * ignored by the filters rather than rejected here, so a stale bookmark still
 * opens the directory.
 */
final class AdminSubscribersRequest extends FormRequest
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
            'status' => ['nullable', 'string', 'max:32'],
            'plan' => ['nullable', 'string', 'max:32'],
            'period' => ['nullable', 'string', 'max:16'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'duration' => ['nullable', 'string', 'max:16'],
            'has_income' => ['nullable', 'in:1,0,true,false'],
            'net_negative' => ['nullable', 'in:1,0,true,false'],
            'has_refund' => ['nullable', 'in:1,0,true,false'],
            'sort' => ['nullable', 'string', 'max:32'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** Everything the admin has chosen, normalised in one place. */
    public function filters(): AdminSubscriberFilters
    {
        return AdminSubscriberFilters::fromArray([
            'q' => $this->query('q'),
            'status' => $this->query('status'),
            'plan' => $this->query('plan'),
            'period' => $this->query('period'),
            'from' => $this->query('from'),
            'to' => $this->query('to'),
            'duration' => $this->query('duration'),
            'has_income' => $this->query('has_income'),
            'net_negative' => $this->query('net_negative'),
            'has_refund' => $this->query('has_refund'),
            'sort' => $this->query('sort'),
        ]);
    }
}
