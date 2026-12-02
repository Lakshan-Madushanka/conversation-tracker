<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BackupSource;
use Database\Factories\DatabaseBackupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One database copy the app has stored on its private backups disk.
 *
 * The row is metadata only: the file itself stays on the disk and is reached
 * through the app's own route. A row whose file has gone missing remains here so
 * the learner sees the copy they made, but it is never offered as a download.
 *
 * @property int $id
 * @property string $public_id
 * @property string $disk
 * @property string $file_name
 * @property string $path
 * @property int $size_bytes
 * @property BackupSource $source
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['public_id', 'disk', 'file_name', 'path', 'size_bytes', 'source'])]
class DatabaseBackup extends Model
{
    /** @use HasFactory<DatabaseBackupFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'source' => BackupSource::class,
        ];
    }
}
