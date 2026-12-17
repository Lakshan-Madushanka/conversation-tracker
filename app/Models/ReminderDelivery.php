<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReminderDeliveryKind;
use App\Enums\ReminderDeliveryStatus;
use App\Models\Concerns\BelongsToLearner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One reminder or missed-day follow-up for a learner's local day.
 *
 * The row is reserved before delivery so the unique learner-and-day key is
 * what guarantees a single nudge even if the scheduler runs twice. Status and
 * attempts record what happened without touching any study data.
 *
 * @property int $id
 * @property int $user_id
 * @property string $local_date
 * @property string $slot_key
 * @property ReminderDeliveryKind $kind
 * @property ReminderDeliveryStatus $status
 * @property string|null $missed_date
 * @property string|null $message_key
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'local_date',
    'slot_key',
    'kind',
    'status',
    'missed_date',
    'message_key',
    'attempts',
    'last_error',
    'sent_at',
])]
class ReminderDelivery extends Model
{
    use BelongsToLearner;

    /** How many times one local day's reminder is tried before it is left failed. */
    public const int MAX_ATTEMPTS = 3;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ReminderDeliveryKind::class,
            'status' => ReminderDeliveryStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
