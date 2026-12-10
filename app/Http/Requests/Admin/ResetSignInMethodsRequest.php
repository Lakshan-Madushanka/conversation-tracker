<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Confirms a sign-in reset by password (when set) and by typing the account's email.
 */
final class ResetSignInMethodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user();
        $needsPassword = $user instanceof User && $user->hasPassword();

        return [
            'current_password' => [
                Rule::when($needsPassword, ['required', 'string', 'current_password'], ['nullable']),
            ],
            'confirm' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password to confirm this change.',
            'current_password.current_password' => 'That password does not match.',
            'confirm.required' => 'Type the account email to confirm.',
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('confirm')) {
                    return;
                }

                $account = $this->route('account');

                if (! $account instanceof User) {
                    return;
                }

                $confirmed = $this->string('confirm')->trim()->lower()->toString();
                $email = mb_strtolower($account->email);

                if ($confirmed !== $email) {
                    $validator->errors()->add('confirm', 'Type the account email to confirm.');
                }
            },
        ];
    }
}
