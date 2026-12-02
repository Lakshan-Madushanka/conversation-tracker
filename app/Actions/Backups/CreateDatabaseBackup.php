<?php

declare(strict_types=1);

namespace App\Actions\Backups;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Writes one complete copy of the database to the private backups disk.
 *
 * The package picks the dump tool for the connection in use, so the same run
 * works for SQLite, MySQL, MariaDB and PostgreSQL without the app knowing which
 * driver is underneath. A run that cannot produce a verified archive hands back
 * null and leaves no stored copy behind: a partial dump is not a backup.
 */
final readonly class CreateDatabaseBackup
{
    /** The private disk configured in config/filesystems.php. */
    public const string DISK = 'backups';

    /**
     * @return array{path: string, name: string, size: int}|null
     */
    public function handle(): ?array
    {
        $name = $this->fileName();
        $disk = Storage::disk(self::DISK);
        $path = $this->storedPath($name);

        try {
            $exitCode = Artisan::call('backup:run', [
                '--only-db' => true,
                '--only-to-disk' => self::DISK,
                '--filename' => $name,
                '--disable-notifications' => true,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            $exitCode = 1;
        }

        if ($exitCode !== 0 || ! $disk->exists($path)) {
            // Nothing incomplete is ever left behind as if it were a backup.
            $disk->delete($path);

            return null;
        }

        return [
            'path' => $disk->path($path),
            'name' => $name,
            'size' => $disk->size($path),
        ];
    }

    /**
     * A name no other run can share, so two backups asked for in the same
     * second are two real files rather than one overwriting the other.
     */
    private function fileName(): string
    {
        return sprintf(
            'spoken-english-database-%s-%s.zip',
            CarbonImmutable::now()->format('Y-m-d-H-i-s'),
            bin2hex(random_bytes(4)),
        );
    }

    /** Where the package stores a run: <backup name>/<file name>. */
    private function storedPath(string $name): string
    {
        return trim((string) config('backup.backup.name'), '/').'/'.$name;
    }
}
