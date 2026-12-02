<?php

declare(strict_types=1);

namespace App\Actions\Backups;

use App\Models\DatabaseBackup;
use App\Support\BackupPath;
use App\Support\BackupSchedule;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Keeps only the newest five stored copies whose files still exist.
 *
 * It runs only after a new, verified copy has been written, so a failed run can
 * never remove a good older file to make room. Copies whose file has already
 * gone missing stay in the list: they are history, not space, and the learner
 * should still see that the copy was made.
 */
final readonly class PruneStoredBackups
{
    public function handle(int $keep = BackupSchedule::RETAINED_COPIES): void
    {
        $existing = DatabaseBackup::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (DatabaseBackup $backup): bool => $this->fileExists($backup))
            ->values();

        $existing->slice($keep)->each(function (DatabaseBackup $backup): void {
            $this->removeFile($backup);
            $backup->delete();
        });
    }

    private function fileExists(DatabaseBackup $backup): bool
    {
        if (! BackupPath::isSafe($backup->path)) {
            return false;
        }

        try {
            return Storage::disk($backup->disk)->exists($backup->path);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    private function removeFile(DatabaseBackup $backup): void
    {
        if (! BackupPath::isSafe($backup->path)) {
            return;
        }

        try {
            Storage::disk($backup->disk)->delete($backup->path);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
