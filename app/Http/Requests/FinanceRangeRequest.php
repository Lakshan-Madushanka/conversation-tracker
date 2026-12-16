<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\FinancePeriod;
use App\Support\FinanceRange;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The granularity and calendar range kept in the finance dashboard address.
 *
 * A value the server does not understand is ignored by the resolver rather
 * than rejected here, so a stale bookmark still opens the dashboard.
 */
final class FinanceRangeRequest extends FormRequest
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
            'period' => ['nullable', 'string'],
            'month' => ['nullable', 'string'],
            'from_month' => ['nullable', 'string'],
            'to_month' => ['nullable', 'string'],
            'from_year' => ['nullable', 'string'],
            'to_year' => ['nullable', 'string'],
        ];
    }

    public function range(): FinanceRange
    {
        $period = FinancePeriod::fromQuery($this->queryString('period'));
        $query = [];

        foreach ($period->selectionKeys() as $key) {
            $query[$key] = $this->queryString($key);
        }

        return FinanceRange::resolve($period, $query);
    }

    private function queryString(string $key): ?string
    {
        $value = $this->query($key);

        return is_string($value) ? $value : null;
    }
}
