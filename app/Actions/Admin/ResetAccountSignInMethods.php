<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\SecurityEvent;
use App\Models\AdminAccountAction;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Resets an account's sign-in state on the operator's instruction.
 *
 * Sessions, known devices and the remember token are cleared, and any
 * two-factor secret and recovery codes are removed.
 */
final class ResetAccountSignInMethods
{
    public function handle(User $target, User $actor): void
    {
        DB::transaction(function () use ($target, $actor): void {
            $target->forceFill([
                'remember_token' => Str::random(60),
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_last_used_at' => null,
            ])->save();

            DB::table('sessions')->where('user_id', $target->getKey())->delete();
            $target->knownDevices()->delete();

            AdminAccountAction::query()->create([
                'actor_id' => $actor->getKey(),
                'target_id' => $target->getKey(),
                'target_email' => $target->email,
                'action' => 'sign_in_methods_reset',
            ]);

            DB::afterCommit(fn () => $target->notify(new SecurityNotice(
                SecurityEvent::TwoFactorRemovedByAdmin,
            )));
        });
    }
}
