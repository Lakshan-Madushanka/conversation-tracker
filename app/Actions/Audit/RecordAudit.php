<?php

declare(strict_types=1);

namespace App\Actions\Audit;

use App\Enums\AuditActorType;
use App\Models\AuditLog;

/**
 * The one door every audit row is written through.
 *
 * Rows are append-only: this action only creates, and nothing in the app
 * updates or deletes an AuditLog. Request context (IP, user agent) is read
 * from the current request when there is one, so scheduled jobs and webhook
 * handlers write clean system rows.
 */
final readonly class RecordAudit
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function handle(
        AuditActorType $actorType,
        string $action,
        ?int $actorId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): AuditLog {
        // In a console or queue context the helper still returns a request,
        // but it carries no client details, so both reads stay null there.
        $request = request();

        return AuditLog::query()->forceCreate([
            'actor_type' => $actorType->value,
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
