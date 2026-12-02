<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DatabaseBackup;
use App\Support\FileSize;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One stored copy as the backup history lists it: the name it was made with,
 * the date, the size, and whether its file can still be read.
 *
 * A copy whose file has gone missing keeps its row and its date but carries no
 * download link, so the learner never presses a button that fails halfway.
 */
final class DatabaseBackupResource extends JsonResource
{
    public function __construct(
        DatabaseBackup $backup,
        private readonly bool $available,
    ) {
        parent::__construct($backup);
    }

    /**
     * @return array{
     *     id: string,
     *     file_name: string,
     *     size_bytes: int,
     *     size_label: string,
     *     made_at: string|null,
     *     source: string,
     *     source_label: string,
     *     available: bool,
     *     download_url: string|null,
     *     delete_url: string
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var DatabaseBackup $backup */
        $backup = $this->resource;

        return [
            'id' => $backup->public_id,
            'file_name' => $backup->file_name,
            'size_bytes' => $backup->size_bytes,
            'size_label' => FileSize::human($backup->size_bytes),
            'made_at' => $backup->created_at?->toIso8601String(),
            'source' => $backup->source->value,
            'source_label' => $backup->source->label(),
            'available' => $this->available,
            'download_url' => $this->available
                ? route('settings.backups.download', $backup->public_id)
                : null,
            'delete_url' => route('settings.backups.destroy', $backup->public_id),
        ];
    }
}
