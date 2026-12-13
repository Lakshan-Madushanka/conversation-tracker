<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\SecurityEvent;
use App\Enums\UserRole;
use App\Models\AdminAccountAction;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Locks an account so it cannot sign in, without deleting or changing any of
 * its study data.
 *
 * The change takes effect at once: every session and known device is removed
 * and the remember token is rotated, so the account is signed out everywhere.
 */
final readonly class SuspendAccount
{
    public function __construct(private RecordAudit $recordAudit) {}

    /**
     * @throws ValidationException when the action is not allowed for this account
     */
    public function handle(User $target, User $actor): void
    {
        if ($target->is($actor)) {
            throw ValidationException::withMessages([
                'confirm' => 'You cannot suspend your own account.',
            ]);
        }

        if ($target->isPendingDeletion()) {
            throw ValidationException::withMessages([
                'confirm' => 'This account is pending deletion and cannot be suspended.',
            ]);
        }

        if ($target->isSuspended()) {
            throw ValidationException::withMessages([
                'confirm' => 'This account is already suspended.',
            ]);
        }

        if ($this->isLastActiveAdmin($target)) {
            throw ValidationException::withMessages([
                'confirm' => 'This is the last active admin, so it cannot be suspended.',
            ]);
        }

        DB::transaction(function () use ($target, $actor): void {
            $target->forceFill([
                'suspended_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('sessions')->where('user_id', $target->getKey())->delete();
            $target->knownDevices()->delete();

            AdminAccountAction::query()->create([
                'actor_id' => $actor->getKey(),
                'target_id' => $target->getKey(),
                'target_email' => $target->email,
                'action' => 'suspended',
            ]);

            $this->recordAudit->handle(
                actorType: AuditActorType::Admin,
                action: AuditAction::AccountSuspended,
                actor: $actor,
                subject: $target,
                newValues: ['suspended_at' => $target->suspended_at?->toIso8601String()],
            );

            DB::afterCommit(fn () => $target->notify(new SecurityNotice(
                SecurityEvent::AccountSuspended,
            )));
        });
    }

    private function isLastActiveAdmin(User $target): bool
    {
        if ($target->role !== UserRole::Admin) {
            return false;
        }

        return User::query()
            ->where('role', UserRole::Admin)
            ->whereNull('deletion_requested_at')
            ->whereNull('suspended_at')
            ->count() === 1;
    }
}
