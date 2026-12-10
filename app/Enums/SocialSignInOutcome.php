<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a Google callback found when it looked for the account behind the
 * provider identity.
 */
enum SocialSignInOutcome
{
    case SignedIn;

    case Restored;

    case Created;

    case CreatedUnverified;

    case ExistingAccount;

    case MissingEmail;

    case Suspended;

    case Unusable;
}
