<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Models\SubscriptionPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The plan the learner picked plus the agreement it is bought under.
 */
final class StartCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', Rule::exists(SubscriptionPlan::class, 'slug')],
            'accepted' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plan.required' => 'Choose a plan to continue.',
            'accepted.accepted' => 'Please accept the agreement to subscribe.',
        ];
    }
}
