<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Support\Turnstile;
use Illuminate\Validation\Validator;

/**
 * Adds the Cloudflare Turnstile challenge to a public auth form.
 *
 * The check runs after the ordinary rules and even when the token is absent,
 * so a production build that lost its secret fails closed instead of skipping
 * the challenge. The lesson the learner sees stays calm and says nothing about
 * the account.
 */
trait VerifiesTurnstile
{
    /**
     * @return array<string, list<string>>
     */
    protected function turnstileRules(): array
    {
        return [
            'cf-turnstile-response' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $token = $this->input('cf-turnstile-response');

                $passes = app(Turnstile::class)->passes(
                    is_string($token) ? $token : null,
                    $this->ip(),
                );

                if (! $passes) {
                    $validator->errors()->add(
                        'cf-turnstile-response',
                        'We could not check that you are human. Please try again.',
                    );
                }
            },
        ];
    }
}
