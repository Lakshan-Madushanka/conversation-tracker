<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A device that has signed in to one account before, remembered by the hash
 * of its cookie token. It exists only to tell a first sign-in from a repeat
 * one, so no raw token is ever stored.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string|null $user_agent
 * @property string|null $ip_address
 * @property CarbonImmutable $last_seen_at
 */
#[Fillable(['user_id', 'token_hash', 'user_agent', 'ip_address', 'last_seen_at'])]
final class KnownDevice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
