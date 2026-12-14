<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One audit row as the viewer shows it: who acted, what happened, what changed
 * and the request details the writer stored.
 *
 * @mixin AuditLog
 */
final class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AuditLog $log */
        $log = $this->resource;
        $causer = $log->causer;

        $changes = $log->attribute_changes;

        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'channel' => $log->log_name,
            'action' => $log->event,
            'label' => $log->description,
            'actor_type' => $log->actor_type->value,
            'actor_type_label' => $log->actor_type->label(),
            'actor' => $causer instanceof User ? $causer->name : null,
            'subject' => $log->subject_type === null ? null : [
                'type' => $this->shortName($log->subject_type),
                'id' => $log->subject_id,
            ],
            'changes' => [
                'old' => $changes?->get('old', []) ?? [],
                'new' => $changes?->get('attributes', []) ?? [],
            ],
            'properties' => $log->properties?->all() ?? [],
        ];
    }

    private function shortName(string $type): string
    {
        $parts = explode('\\', $type);

        return end($parts);
    }
}
