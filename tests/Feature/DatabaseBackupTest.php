<?php

declare(strict_types=1);

use App\Actions\Backups\CreateDatabaseBackup;
use App\Actions\Settings\RecordBackupSuccess;
use App\Enums\BackupSource;
use App\Http\Controllers\DatabaseBackupController;
use App\Models\DatabaseBackup;
use App\Models\PracticeSession;
use App\Models\Setting;
use App\Models\SystemSetting;
use App\Models\User;
use App\Queries\LastBackupAt;
use App\Support\BackupSchedule;
use Carbon\CarbonImmutable;
use Database\Seeders\ExportShowcaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DatabaseBackupReader;

/**
 * The on-demand database backup: one real dump, stored privately, handed over as
 * the same file the learner asked for.
 *
 * These tests run against a file-backed SQLite database because an empty
 * placeholder and a genuine copy look identical until something is restored from
 * them. Each downloaded archive is unpacked and its SQL replayed into a fresh
 * database, so the proof is the learner's proof: the rows they had are the rows
 * the file can bring back.
 */
afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Points the app's own connection at a real SQLite file holding the migrated
 * schema, with the backups disk beside it.
 *
 * A test's in-memory database is not a file the dump tool can read, so a backup of
 * one proves nothing. The connection keeps its name and only its file changes,
 * which is what the app itself would be pointed at, and the copy is then taken
 * from committed rows the way a real run would find them.
 *
 * The in-memory transaction is closed before the connection is handed over: the
 * shared test case rolls the default connection back at the end, and a transaction
 * left open on the connection the rest of the suite shares would break the test
 * that runs next.
 */
function useBackupDatabase(): void
{
    DB::connection('sqlite')->rollBack();

    config([
        'database.connections.sqlite.database' => DatabaseBackupReader::path('database-').'.sqlite',
        'filesystems.disks.backups.root' => DatabaseBackupReader::directory('disk-'),
    ]);

    DB::purge('sqlite');

    // Windows keeps a held file from being removed, and the app is still holding
    // this database when the test's own teardown runs, so the sandbox is released
    // after the test case has rolled back and disconnected.
    test()->beforeApplicationDestroyed(fn () => DatabaseBackupReader::clearTempFiles());

    Artisan::call('migrate:fresh', [
        '--database' => 'sqlite',
        '--no-interaction' => true,
    ]);
}

/**
 * The learner's whole saving: the breadth the showcase seeds, one archived
 * session, and one remembered preference.
 */
function seedTheLearnersWholeLife(): User
{
    // The showcase keeps itself out of every environment but the local one, and
    // the borrowed environment is handed straight back: an app that is not
    // running its tests starts checking CSRF tokens, and the panel's post would
    // never reach the backup.
    app()['env'] = 'local';

    // The migrated file database starts empty, so the learner the suite signed
    // in as before it moved is gone. Sign in as one this database holds, so
    // the seeded rows have their owner beside them — and as an admin, because
    // the whole-database copy is an admin's action.
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);

    test()->seed(ExportShowcaseSeeder::class);

    app()['env'] = 'testing';

    PracticeSession::factory()->archived()->create([
        'session_date' => '2026-10-04 18:00:00',
    ]);

    Setting::query()->create(['key' => 'study_reminder', 'value' => '19:30']);

    // The shared test case rolls the default connection back when the test ends,
    // and by then the default is the file this test moved onto.
    DB::connection()->beginTransaction();

    return $admin;
}

/** Ask for a backup the way the Settings panel does: a plain form post. */
function requestBackup(): TestResponse
{
    return test()->post(route('settings.backup.store'));
}

/** How many rows each table of the live database holds, by table name. */
function liveRowsPerTable(): array
{
    $counts = [];

    foreach (DatabaseBackupReader::tables(DB::connection()->getPdo()) as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return $counts;
}

/**
 * Everything saved, table by table, with the rows a backup is allowed to write
 * left out of the comparison: the system last-backup date and the stored-copy
 * metadata. Neither is learning data.
 *
 * @return array<string, list<object>>
 */
function learningData(): array
{
    $snapshot = [];

    foreach (DatabaseBackupReader::tables(DB::connection()->getPdo()) as $table) {
        if ($table === 'database_backups' || $table === 'system_settings') {
            continue;
        }

        $snapshot[$table] = DB::select('select * from "'.$table.'" order by rowid');
    }

    return $snapshot;
}

it('downloads one real copy that holds every row the database had', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    // Counted before the run, which is allowed to record the date it succeeded.
    $expected = liveRowsPerTable();

    $response = requestBackup()->assertOk();

    $dump = DatabaseBackupReader::dump($response);
    $restored = DatabaseBackupReader::restore($dump['sql']);

    expect($dump['name'])->toEndWith('-database.sql')
        ->and(DatabaseBackupReader::rowsPerTable($restored))
        ->toBe($expected)
        ->and(DB::table('notebooks')->count())->toBeGreaterThan(0)
        ->and(DB::table('collection_item_marks')->count())->toBeGreaterThan(0)
        ->and(DB::table('ratings')->count())->toBeGreaterThan(0)
        ->and(DB::table('custom_review_attempts')->count())->toBeGreaterThan(0);
});

it('keeps the saved words and the archived session readable in the restored copy', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    $notebook = DB::table('notebooks')->where('name', 'Export showcase rivers')->value('name');
    $archivedOn = DB::table('practice_sessions')->whereNotNull('archived_at')->value('archived_at');

    $dump = DatabaseBackupReader::dump(requestBackup()->assertOk());
    $restored = DatabaseBackupReader::restore($dump['sql']);

    expect($restored->query('select name from "notebooks" where name = '.$restored->quote($notebook))->fetchColumn())
        ->toBe($notebook)
        ->and($restored->query('select archived_at from "practice_sessions" where archived_at is not null')->fetchColumn())
        ->toBe($archivedOn);
});

it('stores the copy it hands over on the private backups disk', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    $response = requestBackup()->assertOk();

    $stored = Storage::disk('backups')->files('spoken-english');
    $downloaded = Str::after((string) $response->headers->get('Content-Disposition'), 'filename=');

    expect($stored)->toHaveCount(1)
        ->and($downloaded)->toBe(basename($stored[0]))
        ->and(Storage::disk('backups')->size($stored[0]))->toBeGreaterThan(0);
});

it('names the file the learner was given and records the date it was made', function (): void {
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');

    useBackupDatabase();
    seedTheLearnersWholeLife();

    $response = requestBackup()->assertOk();
    $name = basename(Storage::disk('backups')->files('spoken-english')[0]);

    expect($response->headers->get('Set-Cookie'))
        // The panel shows the name it was handed, and the screen reads this
        // marker itself, so an HttpOnly copy would leave the learner waiting for
        // a confirmation that already happened.
        ->toContain(DatabaseBackupController::DONE_COOKIE.'='.$name)
        ->not->toContain('HttpOnly');

    $this->get(route('settings.backup'))
        ->assertInertia(fn (Assert $page): Assert => $page->where('last_backup_at', '2026-12-01T09:00:00+00:00'));
});

it('writes no learning data while it prepares and stores a backup', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    $before = learningData();

    requestBackup()->assertOk();

    expect(learningData())->toEqual($before);
});

it('stores nothing and leaves the last backup date alone when the dump is unavailable', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    config([
        'database.connections.sqlite.dump.dump_binary_path' => DatabaseBackupReader::directory('missing-tool-'),
    ]);

    requestBackup()
        ->assertRedirect(route('settings.backup'))
        ->assertSessionHas('backup_error');

    expect(Storage::disk('backups')->files('spoken-english'))->toBe([])
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
        ->toBe('2026-11-20 08:00:00');
});

it('answers a run that never started with the same calm failure as a dump that failed', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    // A disk the app cannot open throws before any dump is attempted. Without a
    // guard the admin meets a server error page instead of the message the
    // Backup screen already shows, and the retry it offers.
    config(['filesystems.disks.backups.driver' => 'unconfigured-driver']);

    requestBackup()
        ->assertRedirect(route('settings.backup'))
        ->assertSessionHas('backup_error', 'We could not create a database backup, so nothing was saved. Try again.');

    expect(DatabaseBackup::query()->count())->toBe(0)
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
        ->toBe('2026-11-20 08:00:00');

    // The message promises another try, so a run that failed on the way in has
    // to hand the shared lock back rather than report itself still running.
    config(['filesystems.disks.backups.driver' => 'local']);

    requestBackup()->assertOk();
});

it('runs the daily backup through the same stored path and updates the system last-backup date', function (): void {
    CarbonImmutable::setTestNow('2026-12-02 02:00:00');

    useBackupDatabase();
    seedTheLearnersWholeLife();

    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_KEY, 'value' => '1']);
    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_AT_KEY, 'value' => '2026-12-01 10:00:00']);

    $exitCode = Artisan::call('backup:database-daily');

    $stored = DatabaseBackup::query()->sole();

    expect($exitCode)->toBe(0)
        ->and($stored->source)->toBe(BackupSource::Scheduled)
        // Nobody pressed this button, so nobody is named on the copy. The field
        // records who asked and is not a stand-in for a permission.
        ->and($stored->created_by)->toBeNull()
        ->and(Storage::disk('backups')->exists($stored->path))->toBeTrue()
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
        ->toBe('2026-12-02 02:00:00')
        ->and(SystemSetting::query()->where('key', BackupSchedule::LAST_ATTEMPT_SUCCEEDED_KEY)->value('value'))
        ->toBe('1');
});

it('records the admin who asked for a copy made by hand', function (): void {
    useBackupDatabase();
    $admin = seedTheLearnersWholeLife();

    requestBackup()->assertOk();

    expect(DatabaseBackup::query()->sole()->created_by)->toBe($admin->id);
});

it('does nothing on a schedule the admin has switched off', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    $exitCode = Artisan::call('backup:database-daily');

    expect($exitCode)->toBe(0)
        ->and(DatabaseBackup::query()->count())->toBe(0)
        ->and(Storage::disk('backups')->files('spoken-english'))->toBe([])
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
        ->toBe('2026-11-20 08:00:00')
        ->and(SystemSetting::query()->where('key', BackupSchedule::LAST_ATTEMPT_AT_KEY)->exists())->toBeFalse();
});

it('records a failed daily run without moving the system date or deleting good copies', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_KEY, 'value' => '1']);

    $goodCopies = [];

    foreach (range(1, 5) as $index) {
        $copy = DatabaseBackup::factory()->create();
        Storage::disk('backups')->put($copy->path, 'older-good-copy');
        $goodCopies[] = $copy->path;
    }

    config([
        'database.connections.sqlite.dump.dump_binary_path' => DatabaseBackupReader::directory('missing-tool-'),
    ]);

    $exitCode = Artisan::call('backup:database-daily');

    expect($exitCode)->toBe(1)
        ->and(DatabaseBackup::query()->count())->toBe(5)
        ->and(Storage::disk('backups')->exists($goodCopies[0]))->toBeTrue()
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
        ->toBe('2026-11-20 08:00:00')
        ->and(SystemSetting::query()->where('key', BackupSchedule::LAST_ATTEMPT_SUCCEEDED_KEY)->value('value'))
        ->toBe('0');
});

it('never overwrites one run with another asked for at the same moment', function (): void {
    CarbonImmutable::setTestNow('2026-12-02 02:00:00');

    useBackupDatabase();
    seedTheLearnersWholeLife();

    requestBackup()->assertOk();
    requestBackup()->assertOk();

    $stored = DatabaseBackup::query()->orderBy('id')->get();

    expect($stored)->toHaveCount(2)
        ->and($stored[0]->path)->not->toBe($stored[1]->path)
        ->and($stored[0]->file_name)->not->toBe($stored[1]->file_name)
        ->and(Storage::disk('backups')->exists($stored[0]->path))->toBeTrue()
        ->and(Storage::disk('backups')->exists($stored[1]->path))->toBeTrue();
});

it('says a backup is already running instead of racing a second copy', function (): void {
    useBackupDatabase();
    seedTheLearnersWholeLife();

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    // A run already holds the shared folder the package empties at the start of
    // every backup, so a second run has to stay out of its way.
    $lock = Cache::lock(CreateDatabaseBackup::LOCK_KEY, 60);
    expect($lock->get())->toBeTrue();

    try {
        requestBackup()
            ->assertRedirect(route('settings.backup'))
            ->assertSessionHas(
                'backup_error',
                'A database backup is already running. Nothing was changed on the server; try again when it finishes.',
            );

        expect(DatabaseBackup::query()->count())->toBe(0)
            ->and(Storage::disk('backups')->files('spoken-english'))->toBe([])
            ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
            ->toBe('2026-11-20 08:00:00');
    } finally {
        $lock->release();
    }
});
