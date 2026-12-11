<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One Stripe webhook event the app has answered.
 *
 * The event id is the unique key, so a retry that arrives after a successful
 * handling finds the row and changes nothing. The row is written before the
 * handler runs and stamped when it finishes, so a failed attempt can be removed
 * and retried.
 *
 * @property int $id
 * @property string $stripe_event_id
 * @property string|null $type
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['stripe_event_id', 'type', 'processed_at'])]
class ProcessedWebhookEvent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }
}
