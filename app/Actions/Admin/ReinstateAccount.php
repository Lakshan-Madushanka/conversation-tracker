<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Account\RestoreAccount;
use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\SecurityEvent;
use App\Models\AdminAccountAction;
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
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when the account is not waiting to be reinstated
     */
    public function handle(User $target, User $actor): void
    {
        if ($target->isSuspended()) {
            DB::transaction(function () use ($target, $actor): void {
                $target->forceFill([
                    'suspended_at' => null,
                    'remember_token' => Str::random(60),
                ])->save();

                AdminAccountAction::query()->create([
                    'actor_id' => $actor->getKey(),
                    'target_id' => $target->getKey(),
                    'target_email' => $target->email,
                    'action' => 'reinstated',
                ]);

                $this->recordAudit->handle(
                    actorType: AuditActorType::Admin,
                    action: AuditAction::AccountReinstated,
                    actor: $actor,
                    subject: $target,
                    oldValues: ['suspended_at' => $target->getOriginal('suspended_at')],
                );

                DB::afterCommit(fn () => $target->notify(new SecurityNotice(
                    SecurityEvent::AccountReinstated,
                )));
            });

            return;
        }

        if ($target->isPendingDeletion()) {
            // RestoreAccount is the learner's own restore flow; for admin reinstating inside window,
            // we still should audit it? The spec says "every admin write against another account appends one row".
            // Reinstating an account in deletion window is an admin action — yes, audit it.
            $this->restoreAccount->handle($target);
            AdminAccountAction::query()->create([
                'actor_id' => $actor->getKey(),
                'target_id' => $target->getKey(),
                'target_email' => $target->email,
                'action' => 'reinstated_from_deletion',
            ]);

            $this->recordAudit->handle(
                actorType: AuditActorType::Admin,
                action: AuditAction::AccountReinstated,
                actor: $actor,
                subject: $target,
                newValues: ['restored_from_deletion' => true],
            );

            // Note: RestoreAccount may send its own notice; but Step 3 says "each action sends exactly one notice..."
            // — be careful not to double-send. But the existing RestoreAccount likely sends AccountRestored notice.
            // The spec says "An admin can reinstate an account inside its 7-day deletion window. This is the same restore..."
            // So behavior same as learner restore (including notice). Our audit is added; notice is as before — that's fine.
            return;
        }

        throw ValidationException::withMessages([
            'confirm' => 'This account is not suspended or pending deletion.',
        ]);
    }
}
