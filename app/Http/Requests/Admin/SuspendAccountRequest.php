<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Closure;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Confirms a suspension by asking the admin to type the account's email.
 */
final class SuspendAccountRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'confirm' => ['required', 'string'],
        ];
    }

    /**
     * @return list<Closure(Validator):void>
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
                    $validator->errors()->add(
                        'confirm',
                        'Type the account email to confirm.',
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm.required' => 'Type the account email to confirm.',
        ];
    }
}
