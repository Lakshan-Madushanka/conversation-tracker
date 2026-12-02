<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\DatabaseBackup;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Makes a private stored copy safe to hand to a browser.
 *
 * Retention removes the oldest copies as new ones arrive, so a download must
 * not read the stored file while a run could delete it underneath the response.
 * The copy is moved to a temporary file first and removed once it has been sent.
 * A missing or malformed path returns null rather than starting a download that
 * cannot finish.
 */
final readonly class StoredBackupDownload
{
    public static function prepare(DatabaseBackup $backup): ?string
    {
        if (! BackupPath::isSafe($backup->path)) {
            return null;
        }

        try {
            $disk = Storage::disk($backup->disk);

            if (! $disk->exists($backup->path)) {
                return null;
            }

            $temporary = tempnam(sys_get_temp_dir(), 'spoken-english-backup-');

            if ($temporary === false) {
                return null;
            }

            if (! @copy($disk->path($backup->path), $temporary)) {
                @unlink($temporary);

                return null;
            }

            return $temporary;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
