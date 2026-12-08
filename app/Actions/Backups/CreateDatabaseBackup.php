<?php

declare(strict_types=1);

namespace App\Actions\Backups;

use App\Enums\BackupSource;
use App\Exceptions\DatabaseBackupBusyException;
use App\Models\DatabaseBackup;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes one complete copy of the database to the private backups disk and
 * records the stored copy.
 *
 * The package picks the dump tool for the connection in use, so the same run
 * works for SQLite, MySQL, MariaDB and PostgreSQL without the app knowing which
 * driver is underneath. A run that cannot produce a verified archive hands back
 * null and leaves no stored copy behind: a partial dump is not a backup.
 *
 * Retention runs only after a verified file exists and its row is stored, so a
 * failed run never removes an older good copy to make room for nothing.
 *
 * Runs are serialised: the package empties one shared temporary folder at the
 * start of every run, so two overlapping runs would delete each other's files.
 * A second run waits briefly for the first, then says it is busy rather than
 * risking a corrupted copy.
 *
 * A run started by a person records who it was. The name is audit only: it
 * decides nothing about the copy, and a scheduled run has none.
 */
final readonly class CreateDatabaseBackup
{
    /** The private disk configured in config/filesystems.php. */
    public const string DISK = 'backups';

    /** Shared by every run, on-demand or scheduled, so none overlap. */
    public const string LOCK_KEY = 'database-backup-run';

    /** A crashed worker leaves the lock behind only this long. */
    private const int LOCK_SECONDS = 900;

    /** A second run waits this long for the first one to finish. */
    private const int LOCK_WAIT_SECONDS = 3;

    public function __construct(
        private PruneStoredBackups $prune,
    ) {}

    public function handle(
        BackupSource $source = BackupSource::Manual,
        ?int $createdBy = null,
    ): ?DatabaseBackup {
        try {
            return $this->run($source, $createdBy);
        } catch (DatabaseBackupBusyException $exception) {
            // The one failure the screen words differently, because another copy
            // really is underway and nothing needs retrying.
            throw $exception;
        } catch (Throwable $exception) {
            // A run that never started — an unreachable cache for the lock, a disk
            // the app cannot open — is no backup either, so it is answered the same
            // calm way as a dump that failed rather than as a server error.
            report($exception);

            return null;
        }
    }

    private function run(BackupSource $source, ?int $createdBy): ?DatabaseBackup
    {
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);

        $this->waitForTheRunningCopy($lock);

        try {
            return $this->create($source, $createdBy);
        } finally {
            $lock->release();
        }
    }

    /**
     * Wait in real seconds for the copy already being made, then say so.
     *
     * The wait is measured with `microtime()` rather than the framework's
     * `block()` helper, whose clock follows the app's Carbon time: a backup must
     * keep waiting even when the app's time is frozen.
     */
    private function waitForTheRunningCopy(Lock $lock): void
    {
        $giveUpAt = microtime(true) + self::LOCK_WAIT_SECONDS;

        while (! $lock->get()) {
            if (microtime(true) >= $giveUpAt) {
                throw DatabaseBackupBusyException::whileAnotherRunIsHeld();
            }

            usleep(250_000);
        }
    }

    private function create(BackupSource $source, ?int $createdBy): ?DatabaseBackup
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

        try {
            $backup = DatabaseBackup::query()->create([
                'public_id' => (string) Str::uuid(),
                'disk' => self::DISK,
                'file_name' => $name,
                'path' => $path,
                'size_bytes' => (int) $disk->size($path),
                'source' => $source,
                'created_by' => $createdBy,
            ]);
        } catch (Throwable $exception) {
            // A file the app cannot list is not a stored copy, so it is not left
            // behind as an orphan either.
            report($exception);
            $disk->delete($path);

            return null;
        }

        try {
            $this->prune->handle();
        } catch (Throwable $exception) {
            // Retention must not turn a good new copy into a failed run.
            report($exception);
        }

        return $backup;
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
