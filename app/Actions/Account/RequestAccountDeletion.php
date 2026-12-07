<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\AccountDeletionRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Locks an account and starts the seven-day window in which a sign-in can
 * restore it.
 *
 * Every session ends and the remember token rotates at once, so nobody stays
 * signed in. An admin who is the last one still active cannot delete itself,
 * because that would leave backups unmanageable.
 */
final class RequestAccountDeletion
{
    /**
     * @return CarbonImmutable the moment the purge may remove the account
     *
     * @throws ValidationException when the last active admin tries to delete itself
     */
    public function handle(User $user): CarbonImmutable
    {
        if ($user->role === UserRole::Admin) {
            $activeAdmins = User::query()
                ->where('role', UserRole::Admin)
                ->whereNull('deletion_requested_at')
                ->count();

            if ($activeAdmins === 1) {
                throw ValidationException::withMessages([
                    'confirm' => 'This is the only admin account, so it cannot be deleted.',
                ]);
            }
        }

        $requestedAt = now();
        $user->forceFill([
            'deletion_requested_at' => $requestedAt,
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')->where('user_id', $user->getKey())->delete();

        $purgeAt = AccountDeletionRules::purgeAt($requestedAt);

        $user->notify(new SecurityNotice(
            SecurityEvent::AccountDeletionRequested,
            purgeAt: $purgeAt,
        ));

        return $purgeAt;
    }
}
