<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The state of an account's two-factor authentication, with no secret and no
 * codes. The one-time plaintext list is a separate prop on the Security screen.
 */
final class TwoFactorStatusResource extends JsonResource
{
    /**
     * @return array{
     *     enabled: bool,
     *     pending: bool,
     *     recovery_codes_remaining: int
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'enabled' => $user->hasTwoFactorEnabled(),
            'pending' => $user->hasPendingTwoFactorSetup(),
            'recovery_codes_remaining' => count($user->two_factor_recovery_codes ?? []),
        ];
    }
}
