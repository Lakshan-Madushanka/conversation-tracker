<?php

declare(strict_types=1);

use App\Actions\Backups\CreateDatabaseBackup;
use App\Actions\Backups\PruneStoredBackups;
use App\Actions\Settings\RecordBackupSuccess;
use App\Enums\BackupSource;
use App\Models\DatabaseBackup;
use App\Models\SystemSetting;
use App\Models\User;
use App\Queries\LastBackupAt;
use App\Support\BackupSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The stored backup history, its downloads and removals, and the daily schedule.
 *
 * These tests use stand-in files on a faked disk because the question here is
 * what the admin sees and which copy a route touches, not whether this
 * machine's dump tool works. The real dump is proved in DatabaseBackupTest, and
 * a learner's refusal in AdminBackupAccessTest.
 */
pest()->beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** A stored copy with a real stand-in file on the faked backups disk. */
function storedCopy(array $attributes = []): DatabaseBackup
{
    $backup = DatabaseBackup::factory()->create($attributes);

    Storage::disk('backups')->put($backup->path, 'stand-in-backup-bytes');

    return $backup;
}

it('lists stored copies newest first with the date and size each was made', function (): void {
    Storage::fake('backups');

    $older = storedCopy(['size_bytes' => 2048, 'source' => BackupSource::Scheduled]);
    $older->created_at = CarbonImmutable::parse('2026-11-30 09:00:00');
    $older->save();

    $newer = storedCopy(['size_bytes' => 3_145_728]);
    $newer->created_at = CarbonImmutable::parse('2026-12-01 09:00:00');
    $newer->save();

    $this->get(route('settings.backup'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('backup_retention_limit', 5)
            ->has('stored_backups', 2)
            ->where('stored_backups.0.id', $newer->public_id)
            ->where('stored_backups.0.size_label', '3 MB')
            ->where('stored_backups.0.source', 'manual')
            ->where('stored_backups.0.available', true)
            ->where('stored_backups.1.id', $older->public_id)
            ->where('stored_backups.1.size_label', '2 KB')
            ->where('stored_backups.1.source', 'scheduled')
            ->where('stored_backups.1.made_at', '2026-11-30T09:00:00+00:00')
        );
});

/**
 * Who asked for a copy is kept on the server and nowhere else.
 *
 * The history lists exactly the fields it always did, and a copy outlives the
 * account that made it rather than disappearing with it.
 */
it('keeps the admin who made a copy out of what the history reveals', function (): void {
    Storage::fake('backups');

    $maker = User::factory()->admin()->create(['email' => 'made-the-copy@example.test']);
    $copy = storedCopy(['created_by' => $maker->id]);

    $this->get(route('settings.backup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('stored_backups', 1)
            ->where('stored_backups.0.id', $copy->public_id))
        ->assertDontSee('made-the-copy@example.test')
        ->assertDontSee('created_by');
});

it('still lists a copy after the admin who made it is gone', function (): void {
    Storage::fake('backups');

    $maker = User::factory()->admin()->create();
    $copy = storedCopy(['created_by' => $maker->id]);

    $maker->delete();

    expect(DatabaseBackup::query()->find($copy->id))->not->toBeNull()
        ->and(DatabaseBackup::query()->find($copy->id)?->created_by)->toBeNull();

    $this->get(route('settings.backup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('stored_backups.0.id', $copy->public_id));
});

it('downloads a stored copy again through its own route', function (): void {
    Storage::fake('backups');

    $backup = storedCopy();

    $response = $this->get(route('settings.backups.download', $backup->public_id))
        ->assertOk()
        ->assertDownload($backup->file_name);

    expect(file_get_contents($response->getFile()->getPathname()))
        ->toBe('stand-in-backup-bytes');
});

it('does not download a copy whose file has gone missing', function (): void {
    Storage::fake('backups');

    $backup = DatabaseBackup::factory()->create();

    $this->get(route('settings.backup'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('stored_backups.0.available', false)
            ->where('stored_backups.0.download_url', null)
        );

    $this->get(route('settings.backups.download', $backup->public_id))
        ->assertRedirect(route('settings.backup'))
        ->assertSessionHas('backup_error');
});

it('cannot be reached by an unknown id or a direct storage path', function (): void {
    Storage::fake('backups');

    $backup = storedCopy();

    $this->get('/settings/backups/'.Str::uuid())->assertNotFound();

    // The backups disk is not the served local disk, so a guessed file path is
    // refused rather than streamed. Laravel answers 403 or 404 depending on the
    // serve middleware; neither hands over the file.
    expect($this->get('/storage/backups/'.$backup->path)->status())
        ->toBeIn([403, 404]);
});

it('removes only the chosen copy after the admin confirms', function (): void {
    Storage::fake('backups');

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    $backup = storedCopy();
    $other = storedCopy();

    $this->delete(route('settings.backups.destroy', $backup->public_id))
        ->assertRedirect(route('settings.backup'))
        ->assertSessionHas('backup_notice');

    expect(DatabaseBackup::query()->find($backup->id))->toBeNull()
        ->and(Storage::disk('backups')->exists($backup->path))->toBeFalse()
        ->and(DatabaseBackup::query()->find($other->id))->not->toBeNull()
        ->and(Storage::disk('backups')->exists($other->path))->toBeTrue()
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
        ->toBe('2026-11-20 08:00:00');
});

it('keeps the five newest copies and retires the oldest file', function (): void {
    Storage::fake('backups');

    $copies = [];

    foreach (range(1, 6) as $day) {
        $copy = storedCopy();
        $copy->created_at = CarbonImmutable::parse("2026-11-{$day} 09:00:00");
        $copy->save();
        $copies[] = $copy;
    }

    app(PruneStoredBackups::class)->handle();

    expect(DatabaseBackup::query()->count())->toBe(5)
        ->and(DatabaseBackup::query()->find($copies[0]->id))->toBeNull()
        ->and(Storage::disk('backups')->exists($copies[0]->path))->toBeFalse()
        ->and(DatabaseBackup::query()->find($copies[5]->id))->not->toBeNull()
        ->and(Storage::disk('backups')->exists($copies[5]->path))->toBeTrue();
});

it('does not count a missing file against the five-copy limit', function (): void {
    Storage::fake('backups');

    DatabaseBackup::factory()->create();

    $copies = [];

    foreach (range(1, 5) as $day) {
        $copy = storedCopy();
        $copy->created_at = CarbonImmutable::parse("2026-11-{$day} 09:00:00");
        $copy->save();
        $copies[] = $copy;
    }

    app(PruneStoredBackups::class)->handle();

    expect(DatabaseBackup::query()->count())->toBe(6)
        ->and(Storage::disk('backups')->exists($copies[0]->path))->toBeTrue();
});

it('switches automatic daily backups on and off and shows the choice straight away', function (): void {
    CarbonImmutable::setTestNow('2026-12-02 10:00:00');
    Storage::fake('backups');

    $this->put(route('settings.backup.schedule.update'), ['enabled' => true])
        ->assertRedirect(route('settings.backup'))
        ->assertSessionHas('backup_notice');

    expect(SystemSetting::query()->where('key', BackupSchedule::ENABLED_KEY)->value('value'))->toBe('1');

    $this->get(route('settings.backup'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('backup_schedule.enabled', true)
            ->where('backup_schedule.daily_at', '02:00')
            ->where('backup_schedule.state', 'pending')
            ->where('backup_schedule.expected_at', '2026-12-03T02:00:00+00:00')
        );

    $this->put(route('settings.backup.schedule.update'), ['enabled' => false])
        ->assertRedirect(route('settings.backup'));

    expect(SystemSetting::query()->where('key', BackupSchedule::ENABLED_KEY)->value('value'))->toBe('0');

    $this->get(route('settings.backup'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('backup_schedule.enabled', false)
            ->where('backup_schedule.state', 'off')
        );
});

it('refuses a schedule change that names no state', function (): void {
    $this->put(route('settings.backup.schedule.update'), [])
        ->assertSessionHasErrors('enabled');
});

it('shows a missed daily run with its expected date and leaves the shared date alone', function (): void {
    CarbonImmutable::setTestNow('2026-12-02 10:00:00');

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_KEY, 'value' => '1']);
    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_AT_KEY, 'value' => '2026-12-01 10:00:00']);

    $this->get(route('settings.backup'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('backup_schedule.state', 'missed')
            ->where('backup_schedule.expected_at', '2026-12-02T02:00:00+00:00')
            ->where('last_backup_at', '2026-11-20T08:00:00+00:00')
        );
});

it('shows a failed daily run honestly and leaves the shared date alone', function (): void {
    CarbonImmutable::setTestNow('2026-12-02 10:00:00');

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_KEY, 'value' => '1']);
    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_AT_KEY, 'value' => '2026-12-01 10:00:00']);
    SystemSetting::query()->create(['key' => BackupSchedule::LAST_ATTEMPT_AT_KEY, 'value' => '2026-12-02 02:01:00']);
    SystemSetting::query()->create(['key' => BackupSchedule::LAST_ATTEMPT_SUCCEEDED_KEY, 'value' => '0']);

    $this->get(route('settings.backup'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('backup_schedule.state', 'failed')
            ->where('backup_schedule.last_attempt_succeeded', false)
            ->where('last_backup_at', '2026-11-20T08:00:00+00:00')
        );
});

it('records a daily run that found a backup already being made', function (): void {
    CarbonImmutable::setTestNow('2026-12-02 02:00:00');

    app(RecordBackupSuccess::class)->handle(CarbonImmutable::parse('2026-11-20 08:00:00'));

    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_KEY, 'value' => '1']);
    SystemSetting::query()->create(['key' => BackupSchedule::ENABLED_AT_KEY, 'value' => '2026-12-01 10:00:00']);

    $lock = Cache::lock(CreateDatabaseBackup::LOCK_KEY, 60);
    expect($lock->get())->toBeTrue();

    try {
        // The scheduled run did not happen, so it is reported as a failed
        // attempt rather than pretending the copy already being made was its own.
        expect(Artisan::call('backup:database-daily'))->toBe(1);
    } finally {
        $lock->release();
    }

    expect(DatabaseBackup::query()->count())->toBe(0)
        ->and(SystemSetting::query()->where('key', BackupSchedule::LAST_ATTEMPT_SUCCEEDED_KEY)->value('value'))
        ->toBe('0')
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->value('value'))
        ->toBe('2026-11-20 08:00:00');
});
