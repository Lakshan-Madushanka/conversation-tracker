<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The admin overview payload: the shared window, the finance pulse, the
 * attention metrics, recent change events and the newest accounts.
 *
 * It carries metadata only — identity, status, billing and audit rows — and
 * never a session, notebook, review or progress fact.
 *
 * @phpstan-type Snapshot array{
 *     window: array{period: string, label: string, from: CarbonImmutable, to: CarbonImmutable},
 *     finance: array{mrr_cents: int, active_subscribers: int, on_trial: int, income_cents: int, net_cents: int},
 *     attention: array{past_due: int, grace: int, net_negative: int, negative_margin: int, outstanding_credits: numeric-string},
 *     activity: Collection<int, AuditLog>,
 *     newest_accounts: Collection<int, User>
 * }
 */
final class AdminDashboardResource extends JsonResource
{
    /**
     * @param  Snapshot  $snapshot
     */
    public function __construct(private readonly array $snapshot)
    {
        parent::__construct(null);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'currency' => (string) config('billing.currency'),
            'window' => [
                'period' => $this->snapshot['window']['period'],
                'label' => $this->snapshot['window']['label'],
                'from' => $this->snapshot['window']['from']->toDateString(),
                'to' => $this->snapshot['window']['to']->toDateString(),
            ],
            'finance' => $this->snapshot['finance'],
            'attention' => $this->snapshot['attention'],
            'activity' => $this->activity(),
            'newest_accounts' => $this->newestAccounts(),
        ];
    }

    /**
     * @return list<array{id: int, label: string, actor: string, created_at: string|null}>
     */
    private function activity(): array
    {
        return array_values($this->snapshot['activity']
            ->map(function (AuditLog $log): array {
                $causer = $log->causer;

                return [
                    'id' => (int) $log->id,
                    'label' => (string) ($log->description ?? ''),
                    'actor' => $causer instanceof User ? $causer->name : 'System',
                    'created_at' => $log->created_at?->toIso8601String(),
                ];
            })
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function newestAccounts(): array
    {
        return array_values($this->snapshot['newest_accounts']
            ->map(fn (User $user): array => (new AdminAccountResource($user))->resolve())
            ->all());
    }
}
