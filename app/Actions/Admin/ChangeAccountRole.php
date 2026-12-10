<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\SecurityEvent;
use App\Enums\UserRole;
use App\Models\AdminAccountAction;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes another account's role between learner and admin.
 *
 * The actor is confirmed by the request layer; this action enforces the
 * cross-account rules, revokes the target's sessions, records the audit row and
 * notifies the account.
 */
final class ChangeAccountRole
{
    /**
     * @throws ValidationException when the change is not allowed
     */
    public function handle(User $target, User $actor, UserRole $newRole): void
    {
        if ($target->is($actor)) {
            throw ValidationException::withMessages([
                'role' => 'You cannot change your own role.',
            ]);
        }

        if ($target->isPendingDeletion()) {
            throw ValidationException::withMessages([
                'role' => 'This account is pending deletion, so its role cannot be changed.',
            ]);
        }

        if ($target->role === $newRole) {
            throw ValidationException::withMessages([
                'role' => 'This account already has that role.',
            ]);
        }

        if ($target->role === UserRole::Admin && $newRole === UserRole::Learner && $this->isLastActiveAdmin()) {
            throw ValidationException::withMessages([
                'role' => 'This is the last active admin, so it cannot be demoted.',
            ]);
        }

        $event = $newRole === UserRole::Admin
            ? SecurityEvent::PromotedToAdmin
            : SecurityEvent::DemotedFromAdmin;
        $actionName = $newRole === UserRole::Admin ? 'role_promoted' : 'role_demoted';

        DB::transaction(function () use ($target, $actor, $newRole, $event, $actionName): void {
            $target->forceFill([
                'role' => $newRole,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('sessions')->where('user_id', $target->getKey())->delete();
            $target->knownDevices()->delete();

            AdminAccountAction::query()->create([
                'actor_id' => $actor->getKey(),
                'target_id' => $target->getKey(),
                'target_email' => $target->email,
                'action' => $actionName,
            ]);

            DB::afterCommit(fn () => $target->notify(new SecurityNotice($event)));
        });
    }

    private function isLastActiveAdmin(): bool
    {
        return User::query()
            ->where('role', UserRole::Admin)
            ->whereNull('deletion_requested_at')
            ->whereNull('suspended_at')
            ->count() === 1;
    }
}
