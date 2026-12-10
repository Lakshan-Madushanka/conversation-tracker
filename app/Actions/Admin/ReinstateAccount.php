<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Account\RestoreAccount;
use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gives an inactive account its sign-in back.
 *
 * A suspended account becomes active again with the same credentials and
 * second-factor state it had before. An account inside its deletion window is
 * restored the same way the learner's own sign-in would restore it.
 */
final readonly class ReinstateAccount
{
    public function __construct(
        private RestoreAccount $restoreAccount,
    ) {}

    /**
     * @throws ValidationException when the account is not waiting to be reinstated
     */
    public function handle(User $target): void
    {
        if ($target->isSuspended()) {
            DB::transaction(function () use ($target): void {
                $target->forceFill([
                    'suspended_at' => null,
                    'remember_token' => Str::random(60),
                ])->save();

                DB::afterCommit(fn () => $target->notify(new SecurityNotice(
                    SecurityEvent::AccountReinstated,
                )));
            });

            return;
        }

        if ($target->isPendingDeletion()) {
            $this->restoreAccount->handle($target);

            return;
        }

        throw ValidationException::withMessages([
            'confirm' => 'This account is not suspended or pending deletion.',
        ]);
    }
}
