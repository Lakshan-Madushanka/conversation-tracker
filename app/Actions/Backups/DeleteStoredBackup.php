<?php

declare(strict_types=1);

namespace App\Actions\Backups;

use App\Models\DatabaseBackup;
use App\Support\BackupPath;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Removes one stored copy the learner chose, and nothing else.
 *
 * The file is deleted before its row, so a failed removal leaves the copy in the
 * list rather than hiding a file the app could not remove. Retention and the
 * shared last-backup date are untouched: this says which copy to forget, not
 * that a backup happened.
 */
final readonly class DeleteStoredBackup
{
    public function handle(DatabaseBackup $backup): bool
    {
        // A malformed path never names a real stored copy, so it is not
        // followed. The row still leaves the list, because the learner asked to
        // forget this entry.
        if (BackupPath::isSafe($backup->path)) {
            try {
                $disk = Storage::disk($backup->disk);

                if ($disk->exists($backup->path)) {
                    $disk->delete($backup->path);
                }
            } catch (Throwable $exception) {
                report($exception);

                return false;
            }
        }

        $backup->delete();

        return true;
    }
}
