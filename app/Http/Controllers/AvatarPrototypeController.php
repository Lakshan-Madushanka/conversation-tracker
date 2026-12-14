<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * The local-only avatar spike for Premium AI Mode.
 *
 * It renders the 3D avatar, drives its mouth from speech-synthesis word timing,
 * and reports what the browser supports, so the behaviour can be recorded
 * before AI Mode depends on it.
 */
final class AvatarPrototypeController
{
    public function __invoke(): Response
    {
        abort_unless(app()->environment('local'), 404);

        return Inertia::render('dev/AvatarPrototype');
    }
}
