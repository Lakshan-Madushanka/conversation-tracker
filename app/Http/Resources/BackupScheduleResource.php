<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\BackupScheduleState;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The daily backup switch, its state, and the moment the schedule next expects
 * to run or last should have run.
 *
 * The screen turns this into one calm sentence. Nothing here is a backup date:
 * the shared last-backup date is read separately and only moves on a real
 * success.
 */
final class BackupScheduleResource extends JsonResource
{
    /**
     * @param  array{
     *     enabled: bool,
     *     daily_at: string,
     *     state: BackupScheduleState,
     *     expected_at: CarbonImmutable|null,
     *     last_attempt_at: CarbonImmutable|null,
     *     last_attempt_succeeded: bool|null
     * }  $status
     */
    public function __construct(array $status)
    {
        parent::__construct($status);
    }

    /**
     * @return array{
     *     enabled: bool,
     *     daily_at: string,
     *     state: string,
     *     expected_at: string|null,
     *     last_attempt_at: string|null,
     *     last_attempt_succeeded: bool|null
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var array{
         *     enabled: bool,
         *     daily_at: string,
         *     state: BackupScheduleState,
         *     expected_at: CarbonImmutable|null,
         *     last_attempt_at: CarbonImmutable|null,
         *     last_attempt_succeeded: bool|null
         * } $status
         */
        $status = $this->resource;

        return [
            'enabled' => $status['enabled'],
            'daily_at' => $status['daily_at'],
            'state' => $status['state']->value,
            'expected_at' => $status['expected_at']?->toIso8601String(),
            'last_attempt_at' => $status['last_attempt_at']?->toIso8601String(),
            'last_attempt_succeeded' => $status['last_attempt_succeeded'],
        ];
    }
}
