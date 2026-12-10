<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a role change for another account.
 *
 * The acting admin must confirm with their current password when they have one.
 * Demoting an admin also requires typing the target's email.
 */
final class ChangeAccountRoleRequest extends FormRequest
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

        $account = $this->route('account');
        $targetIsAdmin = $account instanceof User && $account->role->isAdmin();

        $rules = [
            'role' => ['required', 'string', Rule::in(['learner', 'admin'])],
            'current_password' => [
                Rule::when($needsPassword, ['required', 'string', 'current_password'], ['nullable']),
            ],
        ];

        if ($targetIsAdmin) {
            // Demotion requires typing the target's email.
            $rules['confirm'] = ['required', 'string'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => 'Choose a role.',
            'role.in' => 'Choose a role.',
            'current_password.required' => 'Enter your current password to confirm this change.',
            'current_password.current_password' => 'That password does not match.',
            'confirm.required' => 'Type the account email to confirm.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $account = $this->route('account');

                if (! $account instanceof User) {
                    return;
                }

                // Only validate confirm text for a demotion (target is admin, new role is learner).
                $newRole = $this->string('role')->toString();
                if (! $account->role->isAdmin() || $newRole !== 'learner') {
                    return;
                }

                if ($validator->errors()->has('confirm')) {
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
