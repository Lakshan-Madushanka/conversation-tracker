<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\User;
use App\Models\UserAgreement;

/**
 * Records that the learner accepted the current agreement.
 *
 * The version, moment and address are written once per version. Accepting the
 * same version again changes nothing, so a double submit or a retry cannot
 * rewrite the original acceptance.
 */
final class AcceptAgreement
{
    public function handle(User $user, ?string $ipAddress): UserAgreement
    {
        return $user->agreements()->firstOrCreate(
            ['agreement_version' => (string) config('billing.agreement_version')],
            [
                'accepted_at' => now(),
                'ip_address' => $ipAddress,
            ],
        );
    }
}
