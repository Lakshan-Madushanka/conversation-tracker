<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BackupSource;
use App\Models\DatabaseBackup;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DatabaseBackup>
 */
class DatabaseBackupFactory extends Factory
{
    /**
     * The metadata of a stored copy. The file itself is written by the test
     * that needs one, so a factory never touches the backups disk.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $fileName = sprintf(
            'spoken-english-database-%s-%s.zip',
            now()->format('Y-m-d-H-i-s'),
            Str::lower(Str::random(8)),
        );

        return [
            'public_id' => (string) Str::uuid(),
            'disk' => 'backups',
            'file_name' => $fileName,
            'path' => 'spoken-english/'.$fileName,
            'size_bytes' => fake()->numberBetween(1024, 5_000_000),
            'source' => BackupSource::Manual,
        ];
    }

    /** A copy the daily schedule made rather than the learner. */
    public function scheduled(): static
    {
        return $this->state(fn (): array => ['source' => BackupSource::Scheduled]);
    }
}
