<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The keys that remember which avatar speaks.
 *
 * The learner's own pick lives in their settings row; the installation default
 * lives in a system setting an admin writes. Keeping both here means the
 * screen, the shared prop and the admin card cannot drift apart.
 */
final class AvatarPreference
{
    public const string STYLE_KEY = 'avatar.style';

    public const string DEFAULT_STYLE_KEY = 'avatar.default_style';

    private function __construct() {}
}
