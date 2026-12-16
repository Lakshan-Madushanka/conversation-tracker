<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The one place a signed-in account's landing address is decided.
 *
 * An admin lands on the admin overview and every learner lands on Home. A safe
 * remembered address always wins, so a guest sent to sign in from a deeper
 * screen returns there.
 */
final class LandingPage
{
    public static function for(Request $request, User $user): string
    {
        return SafeIntendedUrl::pull($request) ?? self::defaultFor($user);
    }

    public static function defaultFor(User $user): string
    {
        return $user->role->isAdmin()
            ? route('admin.dashboard')
            : route('home');
    }
}
