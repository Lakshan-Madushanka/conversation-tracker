<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PDO;
use ZipArchive;

/**
 * Reads back the database copy a backup handed over.
 *
 * A backup is only worth what it can restore, so a test of one cannot stop at a
 * zip that exists and is not empty. Each archive here is unpacked, its SQL
 * replayed into a fresh SQLite file, and the copy is asked the same questions the
 * live database is asked. Anything the dump lost shows up as a difference.
 */
final class DatabaseBackupReader
{
    /** Every file and folder a backup test writes, removed once it has read them. */
    private static ?string $sandbox = null;

    /**
     * Reopened databases, released before the sandbox they live in is removed.
     *
     * @var list<PDO>
     */
    private static array $databases = [];

    /** The path of one file inside the sandbox, which no other run collides with. */
    public static function path(string $prefix): string
    {
        return self::sandbox().DIRECTORY_SEPARATOR.$prefix.Str::uuid()->toString();
    }

    /** One folder inside the sandbox, created and returned. */
    public static function directory(string $prefix): string
    {
        $path = self::path($prefix);
        mkdir($path, 0777, true);

        return $path;
    }

    /**
     * The one database dump inside a downloaded archive, by name and by SQL.
     *
     *     * @return array{name: string, sql: string}
     */
    public static function dump(TestResponse $response): array
    {
        $archive = self::path('downloaded-').'.zip';
        file_put_contents($archive, (string) file_get_contents($response->getFile()->getPathname()));

        $zip = new ZipArchive;
        $zip->open($archive);

        $dumps = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (str_ends_with($name, '.sql')) {
                $dumps[] = $name;
            }
        }

        $name = $dumps[0] ?? '';
        $sql = $name === '' ? '' : (string) $zip->getFromName($name);

        $zip->close();

        return ['name' => $name, 'sql' => $sql];
    }

    /** A working database rebuilt from a dump, ready to be queried. */
    public static function restore(string $sql): PDO
    {
        $database = new PDO('sqlite:'.self::path('restored-').'.sqlite');
        $database->exec($sql);

        self::$databases[] = $database;

        return $database;
    }

    /**
     * How many rows each table of a database holds, by table name.
     *
     * @return array<string, int>
     */
    public static function rowsPerTable(PDO $database): array
    {
        $tables = self::tables($database);
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = (int) $database->query('select count(*) from "'.$table.'"')->fetchColumn();
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    public static function tables(PDO $database): array
    {
        return $database->query(
            "select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name",
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Removes the sandbox a run wrote, so no backup test leaves files behind. */
    public static function clearTempFiles(): void
    {
        $sandbox = self::$sandbox;
        self::$sandbox = null;
        self::$databases = [];

        if ($sandbox === null || ! is_dir($sandbox)) {
            return;
        }

        self::remove($sandbox);
    }

    /** The folder every backup test writes inside, created the first time one asks. */
    private static function sandbox(): string
    {
        $sandbox = self::$sandbox ??= sys_get_temp_dir().DIRECTORY_SEPARATOR.'spoken-english-backup-tests';

        if (! is_dir($sandbox)) {
            mkdir($sandbox, 0777, true);
        }

        return $sandbox;
    }

    private static function remove(string $path): void
    {
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $child = $path.DIRECTORY_SEPARATOR.$entry;

            is_dir($child) ? self::remove($child) : unlink($child);
        }

        rmdir($path);
    }
}
