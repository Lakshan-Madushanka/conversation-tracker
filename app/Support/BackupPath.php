<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The one shape a stored backup path is allowed to have.
 *
 * A path is stored with the metadata and read back when a learner downloads a
 * copy, so it must never be able to point outside the private backups disk. A
 * row can only be reached through its UUID, but the path is still checked: a
 * malformed row becomes a calm "unavailable" instead of reading another file.
 */
final readonly class BackupPath
{
    /** Whether a stored path names one zip inside the backup's own folder. */
    public static function isSafe(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            return false;
        }

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            return false;
        }

        if (in_array('..', explode('/', $path), true)) {
            return false;
        }

        return str_starts_with($path, self::folder().'/') && str_ends_with($path, '.zip');
    }

    /** The folder the backup package writes inside the disk. */
    private static function folder(): string
    {
        return trim((string) config('backup.backup.name'), '/');
    }
}
