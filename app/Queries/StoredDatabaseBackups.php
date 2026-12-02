<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\DatabaseBackup;
use App\Support\BackupPath;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The stored database copies, newest first, each with whether its file is still
 * on the disk.
 *
 * Availability is read here rather than on the model because it needs the
 * filesystem: a copy whose file has gone missing stays in the list so the
 * learner's history is not quietly rewritten, but the screen must not offer a
 * download that would fail halfway.
 */
final readonly class StoredDatabaseBackups
{
    /**
     * @return list<array{backup: DatabaseBackup, available: bool}>
     */
    public function list(): array
    {
        $stored = [];

        $backups = DatabaseBackup::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        foreach ($backups as $backup) {
            $stored[] = [
                'backup' => $backup,
                'available' => $this->fileExists($backup),
            ];
        }

        return $stored;
    }

    /** The number of stored copies whose file can still be read. */
    public function availableCount(): int
    {
        return count(array_filter(
            $this->list(),
            fn (array $stored): bool => $stored['available'],
        ));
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
}
