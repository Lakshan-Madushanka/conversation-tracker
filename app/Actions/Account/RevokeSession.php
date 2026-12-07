<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use App\Support\SessionToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends one session named by its public id.
 *
 * The rows are read only for this account, and the match is made in constant
 * time. A public id that names nothing returns null, so a guessed id is a
 * missing row rather than another learner's session.
 */
final class RevokeSession
{
    public function handle(int $userId, string $publicId): ?string
    {
        $match = null;

        foreach (DB::table('sessions')->where('user_id', $userId)->pluck('id') as $id) {
            $sessionId = (string) $id;

            if (hash_equals(SessionToken::publicId($sessionId), $publicId)) {
                $match = $sessionId;

                break;
            }
        }

        if ($match === null) {
            return null;
        }

        DB::table('sessions')
            ->where('user_id', $userId)
            ->where('id', $match)
            ->delete();

        $user = User::query()->find($userId);

        if ($user !== null) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();
        }

        return $match;
    }
}
