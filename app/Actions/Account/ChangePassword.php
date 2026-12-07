<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Changes the password after the current one has been confirmed.
 *
 * The remember token rotates and every other session ends, so a remembered
 * browser elsewhere cannot silently sign back in. The current session stays.
 */
final class ChangePassword
{
    public function handle(
        User $user,
        string $password,
        string $currentSessionId,
    ): void {
        $user->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $currentSessionId)
            ->delete();

        $user->notify(new SecurityNotice(SecurityEvent::PasswordChanged));
    }
}
