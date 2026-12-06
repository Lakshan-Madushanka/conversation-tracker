<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToLearner;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One preference the learner's app remembers across visits, held as a plain
 * key and value so a new setting never needs a migration of its own.
 *
 * @property int $id
 * @property int $user_id
 * @property string $key
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use BelongsToLearner, HasFactory;
}
