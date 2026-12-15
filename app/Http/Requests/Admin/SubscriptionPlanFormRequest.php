<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\Money;
use App\Support\NumericString;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The plan card an admin is about to sell: the name and tagline the learner
 * reads, the monthly price, the credit allowance, what one credit is worth,
 * and the ordered feature lines printed on the card.
 *
 * Shared by create and update; the slug never moves, so it is not an input.
 *
 * @phpstan-type Attributes array{
 *     name: string,
 *     label: string|null,
 *     price_cents: int,
 *     credits: int,
 *     credit_value: string,
 *     description: string|null,
 *     stripe_price_id: string|null,
 * }
 */
abstract class SubscriptionPlanFormRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'label' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'credits' => ['required', 'integer', 'between:1,1000000'],
            'credit_value' => ['required', 'numeric', 'regex:/^\d{1,3}(\.\d{1,8})?$/', 'between:0.00000001,1'],
            'description' => ['nullable', 'string', 'max:300'],
            'stripe_price_id' => ['nullable', 'string', 'max:255'],
            'features' => ['required', 'array', 'between:1,20'],
            'features.*' => ['required', 'string', 'min:2', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Give the plan a name the learner will read on the card.',
            'price.gt' => 'Enter a price above zero.',
            'credit_value.regex' => 'Enter the value of one credit as a decimal, like 0.01.',
            'credit_value.between' => 'One credit must be worth between $0.00000001 and $1.00.',
            'features.required' => 'List at least one feature for the card.',
        ];
    }

    /**
     * The plan columns, with the displayed dollar price converted to cents.
     *
     * @return Attributes
     */
    public function planAttributes(): array
    {
        $price = (string) $this->validated('price');

        return [
            'name' => (string) $this->validated('name'),
            'label' => $this->validated('label') === null ? null : (string) $this->validated('label'),
            'price_cents' => Money::toCents(NumericString::of($price)),
            'credits' => (int) $this->validated('credits'),
            'credit_value' => (string) $this->validated('credit_value'),
            'description' => $this->validated('description') === null ? null : (string) $this->validated('description'),
            'stripe_price_id' => $this->validated('stripe_price_id') === null || $this->validated('stripe_price_id') === ''
                ? null
                : (string) $this->validated('stripe_price_id'),
        ];
    }

    /**
     * The feature lines in the order the admin arranged them.
     *
     * @return list<string>
     */
    public function featureBodies(): array
    {
        /** @var list<string> $features */
        $features = array_values(array_map(strval(...), (array) $this->validated('features')));

        return $features;
    }
}
