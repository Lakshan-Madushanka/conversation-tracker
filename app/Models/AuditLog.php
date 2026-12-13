<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuditActorType;
use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * One append-only audit row.
 *
 * This is the app's custom model for spatie/laravel-activitylog: the package
 * supplies the writer, the subject/causer morphs and the old/new changes, and
 * this class points it at the existing audit_logs table, adds the actor_type
 * the package cannot express, and refuses every write after the insert.
 *
 * Rows are written through the RecordAudit action and never updated or
 * deleted. The database user should have no UPDATE or DELETE rights on the
 * table, because raw SQL bypasses both the model and the builder.
 *
 * @property int $id
 * @property string|null $log_name
 * @property string|null $description
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $event
 * @property string|null $causer_type
 * @property int|null $causer_id
 * @property AuditActorType $actor_type
 * @property Collection<string, mixed>|null $attribute_changes
 * @property Collection<string, mixed>|null $properties
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'log_name',
    'description',
    'subject_type',
    'subject_id',
    'event',
    'causer_type',
    'causer_id',
    'actor_type',
    'attribute_changes',
    'properties',
])]
#[Table(name: 'audit_logs')]
#[UseEloquentBuilder(AuditLogBuilder::class)]
final class AuditLog extends Activity
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actor_type' => AuditActorType::class,
            'subject_id' => 'integer',
            'causer_id' => 'integer',
            'attribute_changes' => 'collection',
            'properties' => 'collection',
        ];
    }

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Audit rows are append-only.');
        });

        self::deleting(static function (): never {
            throw new LogicException('Audit rows are append-only.');
        });
    }
}
