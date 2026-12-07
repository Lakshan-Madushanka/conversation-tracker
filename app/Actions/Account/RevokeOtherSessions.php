<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends every session except the one making the request, and rotates the
 * remember token so a remembered browser elsewhere cannot sign back in.
 */
final class RevokeOtherSessions
{
    public function handle(int $userId, string $currentSessionId): int
    {
        $deleted = DB::table('sessions')
            ->where('user_id', $userId)
            ->where('id', '!=', $currentSessionId)
            ->delete();

        $user = User::query()->find($userId);

        if ($user !== null) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();
        }

        return $deleted;
    }
}
