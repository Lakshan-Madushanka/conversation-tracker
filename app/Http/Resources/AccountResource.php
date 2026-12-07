<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The account's profile and the state of its two pending changes.
 *
 * The purge moment is derived from the request timestamp, so the screen and
 * the scheduled command read the same seven-day rule.
 */
final class AccountResource extends JsonResource
{
    public function __construct(User $user)
    {
        parent::__construct($user);
    }

    /**
     * @return array{
     *     name: string,
     *     email: string,
     *     pending_email: string|null,
     *     deletion_scheduled_for: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'name' => $user->name,
            'email' => $user->email,
            'pending_email' => $user->pending_email,
            'deletion_scheduled_for' => $user->purgeScheduledFor()?->toIso8601String(),
        ];
    }
}
