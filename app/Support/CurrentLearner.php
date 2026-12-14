<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * The one place that answers "who is the learner writing right now".
 *
 * Web requests resolve the signed-in user. Tests and seeders that run outside
 * a signed-in request wrap their work in `runAs()`, which supplies the learner
 * for the duration of the callback. When nothing supplies a learner, an
 * owner-assigning write fails loudly instead of writing an unowned row.
 */
final class CurrentLearner
{
    private static ?int $override = null;

    /** The signed-in learner's id, or null when nobody is signed in. */
    public static function id(): ?int
    {
        if (self::$override !== null) {
            return self::$override;
        }

        $id = Auth::guard('web')->id();

        return $id === null ? null : (int) $id;
    }

    /** The signed-in learner's id, or a loud failure when there is none. */
    public static function requireId(): int
    {
        return self::id() ?? throw new RuntimeException(
            'An owner is required to write this row, but no learner is signed in.',
        );
    }

    /** The signed-in learner, or null when nobody is signed in. */
    public static function user(): ?User
    {
        $id = self::id();

        return $id === null ? null : User::query()->find($id);
    }

    /** The signed-in learner, or a loud failure when there is none. */
    public static function require(): User
    {
        return self::user() ?? throw new RuntimeException(
            'A learner is required here, but nobody is signed in.',
        );
    }

    /**
     * Run the callback as the given learner, restoring the previous answer
     * afterwards. Used by seeders and tests that act outside a request.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function runAs(User $user, Closure $callback): mixed
    {
        $previous = self::$override;
        self::$override = (int) $user->getKey();

        try {
            return $callback();
        } finally {
            self::$override = $previous;
        }
    }
}
