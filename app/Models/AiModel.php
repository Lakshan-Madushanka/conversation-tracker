<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Factories\AiModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A priced AI model row — the rate history the cost calculator charges from.
 *
 * Rates are historical, not edited in place: a price change inserts a new row
 * with a later effective_from, so old usage keeps the rate it was charged at.
 * Rates are dollars per one million tokens.
 *
 * @property int $id
 * @property string $provider
 * @property string $model
 * @property string|null $display_name
 * @property string $input_rate
 * @property string $output_rate
 * @property string|null $cached_input_rate
 * @property bool $is_active
 * @property Carbon $effective_from
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'provider',
    'model',
    'display_name',
    'input_rate',
    'output_rate',
    'cached_input_rate',
    'is_active',
    'effective_from',
])]
final class AiModel extends Model
{
    /** @use HasFactory<AiModelFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_rate' => 'decimal:8',
            'output_rate' => 'decimal:8',
            'cached_input_rate' => 'decimal:8',
            'is_active' => 'boolean',
            'effective_from' => 'datetime',
        ];
    }

    /**
     * The rate rows now in force, newest effective date first. Phase 3 will
     * let an admin pick per feature; until then the single newest row answers.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function currentlyActive(Builder $query, ?CarbonImmutable $now = null): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('effective_from', '<=', $now ?? now())
            ->orderByDesc('effective_from')
            ->orderByDesc('id');
    }
}
