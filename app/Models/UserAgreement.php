<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One acceptance of the Premium agreement.
 *
 * The row is append-only: the version, the moment and the address it was
 * accepted from are kept so a later version change cannot rewrite history.
 *
 * @property int $id
 * @property int $user_id
 * @property string $agreement_version
 * @property Carbon $accepted_at
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['agreement_version', 'accepted_at', 'ip_address'])]
class UserAgreement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
