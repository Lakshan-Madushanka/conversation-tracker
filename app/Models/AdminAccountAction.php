<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One recorded admin action taken against another account.
 *
 * Rows are append-only and keep a snapshot of the target's email so history
 * remains readable after the account is purged. Actor and target references are
 * nullable to survive deletions.
 *
 * @property int $id
 * @property int|null $actor_id
 * @property int|null $target_id
 * @property string $target_email
 * @property string $action
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'actor_id',
    'target_id',
    'target_email',
    'action',
])]
class AdminAccountAction extends Model
{
    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }
}
