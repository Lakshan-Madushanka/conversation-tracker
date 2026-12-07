<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;

/**
 * Parks a verified credential while the second factor is checked.
 *
 * The learner is not authenticated yet. The session is regenerated before the
 * pending keys are written, so a session fixed before sign-in is discarded. The
 * state expires after ten minutes, and every read is defensive: a missing or
 * malformed state simply means "no challenge in progress".
 */
final readonly class BeginTwoFactorChallenge
{
    public const string SESSION_KEY = 'two_factor';

    /** How long a verified password may wait for its code. */
    public const int LIFETIME_SECONDS = 600;

    public function handle(User $user, bool $remember, bool $restore): void
    {
        session()->regenerate();

        session()->put(self::SESSION_KEY, [
            'user_id' => (int) $user->getKey(),
            'remember' => $remember,
            'restore' => $restore,
            'started_at' => now()->getTimestamp(),
        ]);
    }

    /**
     * Read the pending challenge without consuming it, so a wrong code can be
     * retried. An expired or malformed state is cleared and reported as none.
     *
     * @return array{user: User, remember: bool, restore: bool}|null
     */
    public static function pending(): ?array
    {
        $state = session(self::SESSION_KEY);

        if (! is_array($state)) {
            self::clear();

            return null;
        }

        $userId = $state['user_id'] ?? null;
        $startedAt = $state['started_at'] ?? null;

        if (! is_int($userId) || ! is_int($startedAt)) {
            self::clear();

            return null;
        }

        if ($startedAt + self::LIFETIME_SECONDS <= now()->getTimestamp()) {
            self::clear();

            return null;
        }

        $user = User::query()->find($userId);

        if (! $user instanceof User) {
            self::clear();

            return null;
        }

        return [
            'user' => $user,
            'remember' => (bool) ($state['remember'] ?? false),
            'restore' => (bool) ($state['restore'] ?? false),
        ];
    }

    public static function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
