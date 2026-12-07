<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\DeviceDescription;
use App\Support\SessionToken;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One active session as the Security screen lists it: a readable device, the
 * address it last came from, when it was last active and whether it is the
 * browser reading the list.
 *
 * The session is named by its public hash; the raw database id never leaves
 * the server.
 */
final class ActiveSessionResource extends JsonResource
{
    public function __construct(
        object $row,
        private readonly string $currentSessionId,
    ) {
        parent::__construct($row);
    }

    /**
     * @return array{
     *     id: string,
     *     device: string,
     *     ip_address: string|null,
     *     last_active_at: string,
     *     is_current: bool
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int} $row */
        $row = $this->resource;
        $sessionId = (string) $row->id;

        return [
            'id' => SessionToken::publicId($sessionId),
            'device' => DeviceDescription::fromUserAgent($row->user_agent),
            'ip_address' => $row->ip_address,
            'last_active_at' => CarbonImmutable::createFromTimestamp(
                (int) $row->last_activity,
            )->toIso8601String(),
            'is_current' => $sessionId === $this->currentSessionId,
        ];
    }
}
