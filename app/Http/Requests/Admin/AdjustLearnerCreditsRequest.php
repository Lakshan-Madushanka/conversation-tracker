<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The bounds for an admin's manual credit adjustment.
 *
 * The learner is named by the email the admin already sees on the account
 * screen. A reason is mandatory: a credit movement without one is not an
 * adjustment, it is an unexplained change to a learner's balance.
 */
final class AdjustLearnerCreditsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255', Rule::exists('users', 'email')],
            'credits' => ['required', 'numeric', 'not_in:0', 'between:-1000000,1000000'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.exists' => 'There is no account with that email address.',
            'credits.not_in' => 'Enter a positive number to add credits or a negative one to take them away.',
            'reason.required' => 'Say why the credits are being adjusted.',
            'reason.min' => 'Give a reason a later reader can understand.',
        ];
    }
}
