<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\NotificationVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * One notice in the shape every inbox surface reads.
 *
 * The stored payload is the same content the email was built from, so the list,
 * the bell preview and the pinned alerts cannot state an event differently from
 * the mail the learner received. `read` is the answer the interface needs rather
 * than a timestamp it would have to compare itself.
 */
final class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DatabaseNotification $row */
        $row = $this->resource;

        /** @var array{type: string, title: string, lines: list<string>, action: array{label: string, url: string}, variant: string, alert: bool} $data */
        $data = $row->data;

        $variant = NotificationVariant::tryFrom($data['variant']);

        return [
            'id' => (string) $row->getKey(),
            'event' => $data['type'],
            'title' => $data['title'],
            'lines' => $data['lines'],
            'action' => $data['action'],
            'variant' => $data['variant'],
            'variant_label' => $variant?->label(),
            'alert' => $data['alert'],
            'read' => $row->read_at !== null,
            'created_at' => $row->created_at?->toIso8601String(),
        ];
    }
}
