<?php

declare(strict_types=1);

use App\Models\DatabaseBackup;
use App\Models\SystemSetting;
use App\Models\User;
use App\Queries\LastBackupAt;
use App\Support\BackupSchedule;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The whole-database backup is an admin tool, not a learner one.
 *
 * A learner's own export stays open to them; every route that dumps, lists,
 * downloads or removes a server-wide copy is refused, and a refusal writes,
 * removes and reveals nothing.
 */

/**
 * One backup route a learner must never reach, with a stored copy beside it.
 *
 * The copy is made here rather than in a dataset because PHPUnit builds
 * datasets before the schema exists.
 *
 * @return array{method: string, url: string, copy: DatabaseBackup}
 */
function aBackupRoute(string $which): array
{
    $copy = DatabaseBackup::factory()->create();
    Storage::disk('backups')->put($copy->path, 'stand-in-backup-bytes');

    return match ($which) {
        'store' => ['method' => 'post', 'url' => route('settings.backup.store'), 'copy' => $copy],
        'download' => ['method' => 'get', 'url' => route('settings.backups.download', $copy->public_id), 'copy' => $copy],
        'destroy' => ['method' => 'delete', 'url' => route('settings.backups.destroy', $copy->public_id), 'copy' => $copy],
        'schedule' => ['method' => 'put', 'url' => route('settings.backup.schedule.update'), 'copy' => $copy],
    };
}

it('refuses a learner every backup route', function (string $which): void {
    Storage::fake('backups');

    $route = aBackupRoute($which);

    $this->{$route['method']}($route['url'])->assertForbidden();
})->with(['store', 'download', 'destroy', 'schedule']);

it('writes and removes nothing on a refused backup request', function (string $which): void {
    Storage::fake('backups');

    $route = aBackupRoute($which);
    $before = SystemSetting::query()->pluck('value', 'key')->all();

    $this->{$route['method']}($route['url'])->assertForbidden();

    expect(DatabaseBackup::query()->find($route['copy']->id))->not->toBeNull()
        ->and(Storage::disk('backups')->exists($route['copy']->path))->toBeTrue()
        ->and(SystemSetting::query()->pluck('value', 'key')->all())->toBe($before);
})->with(['store', 'download', 'destroy', 'schedule']);

it('sends a guest to sign in rather than answering 403', function (string $which): void {
    Storage::fake('backups');

    asGuest();

    $route = aBackupRoute($which);

    $this->{$route['method']}($route['url'])->assertRedirect(route('login'));
})->with(['store', 'download', 'destroy', 'schedule']);

it('lets an admin reach every backup route', function (string $which): void {
    Storage::fake('backups');

    $this->actingAs(User::factory()->admin()->create());

    $route = aBackupRoute($which);

    expect($this->{$route['method']}($route['url'])->getStatusCode())->not->toBe(403);
})->with(['store', 'download', 'destroy', 'schedule']);

it('refuses a learner a stored copy regardless of who was signed in when it was made', function (): void {
    Storage::fake('backups');

    $copy = DatabaseBackup::factory()->create();
    Storage::disk('backups')->put($copy->path, 'stand-in-backup-bytes');

    $this->actingAs(User::factory()->create())
        ->delete(route('settings.backups.destroy', $copy->public_id))
        ->assertForbidden();

    expect(DatabaseBackup::query()->find($copy->id))->not->toBeNull();
});

it('refuses a learner the backup screen and opens it for an admin', function (): void {
    Storage::fake('backups');

    $this->get(route('settings.backup'))->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('settings.backup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('settings/Backup'));
});

it('keeps every backup prop out of what the export screen shares with a learner', function (): void {
    Storage::fake('backups');

    $copy = DatabaseBackup::factory()->create();
    Storage::disk('backups')->put($copy->path, 'stand-in-backup-bytes');

    $response = $this->get(route('settings.export'));

    $response->assertInertia(fn (Assert $page): Assert => $page
        ->component('settings/Export')
        ->missing('stored_backups')
        ->missing('backup_schedule')
        ->missing('backup_retention_limit')
        ->missing('last_backup_at')
        ->missing('backup_error')
        ->missing('backup_notice')
    );

    // A copy cannot be discovered by reading what the page already holds.
    expect($response->getContent())->not->toContain($copy->public_id);
});

it('switches the daily schedule on for an admin without inventing a backup date', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->put(route('settings.backup.schedule.update'), ['enabled' => true])
        ->assertSessionHas('backup_notice');

    expect(SystemSetting::query()->where('key', BackupSchedule::ENABLED_KEY)->value('value'))->toBe('1')
        ->and(SystemSetting::query()->where('key', LastBackupAt::KEY)->exists())->toBeFalse();
});
