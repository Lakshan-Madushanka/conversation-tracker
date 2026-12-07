<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SocialAccount;
use App\Support\SocialProviders;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A connected provider as the Security screen shows it: which provider, its
 * calm label, and the address it reported.
 *
 * The provider's own user id never leaves the server.
 */
final class SocialAccountResource extends JsonResource
{
    /**
     * @return array{
     *     provider: string,
     *     label: string,
     *     email: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var SocialAccount $account */
        $account = $this->resource;

        return [
            'provider' => $account->provider,
            'label' => SocialProviders::label($account->provider),
            'email' => $account->email,
        ];
    }
}
