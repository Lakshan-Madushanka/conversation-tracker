<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One account on the admin list: its identity and status, and nothing about
 * what it holds.
 *
 * The last sign-in is the aggregate the query added from the newest known
 * device. It arrives as a raw SQL value, so it is parsed here rather than read
 * as a cast attribute.
 */
final class AdminAccountResource extends JsonResource
{
    public function __construct(User $user)
    {
        parent::__construct($user);
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     role: string,
     *     role_label: string,
     *     verified: bool,
     *     status: string,
     *     status_label: string,
     *     created_at: string|null,
     *     last_sign_in_at: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $lastSignIn = $user->getAttribute('last_sign_in_at');
        $status = $user->accountStatus();

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'role_label' => $user->role->label(),
            'verified' => $user->email_verified_at !== null,
            'status' => $status->value,
            'status_label' => $status->label(),
            'created_at' => $user->created_at?->toIso8601String(),
            'last_sign_in_at' => is_string($lastSignIn)
                ? CarbonImmutable::parse($lastSignIn)->toIso8601String()
                : null,
        ];
    }
}
