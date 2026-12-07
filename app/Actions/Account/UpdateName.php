<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;

/**
 * Saves the name the learner wants to be addressed by. Name changes are not
 * sensitive, so they send no security notice.
 */
final class UpdateName
{
    public function handle(User $user, string $name): void
    {
        $user->forceFill(['name' => trim($name)])->save();
    }
}
