<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\SubscriberStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the subscribers directory.
 *
 * The billing figures are the scalar subqueries the directory query selected,
 * so they arrive as raw SQL values parsed here rather than as cast attributes.
 * The status is derived the same way the query's status filters derive it: the
 * subscription that currently, or most recently, covers the account, with the
 * still-running generic trial as the fallback. Nothing past billing and
 * identity is shaped into this payload.
 */
final class AdminSubscriberResource extends JsonResource
{
    public function __construct(User $user)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $now = CarbonImmutable::now();
        $status = $this->status($user, $now);
        $subscribedAt = $this->date($user->getAttribute('first_subscribed_at'));
        $endsAt = $this->date($user->getAttribute('sub_ends_at'));
        $periodEnd = $this->date($user->getAttribute('period_end_at'));
        $lastPaid = $this->date($user->getAttribute('last_paid_at'));
        $lastAi = $this->date($user->getAttribute('last_ai_at'));
        $lastPaidCents = $user->getAttribute('last_paid_cents');
        /** @var numeric-string $balance */
        $balance = (string) ($user->getAttribute('credit_balance') ?? '0');

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $status->value,
            'status_label' => $status->label(),
            'payment_issue' => $status === SubscriberStatus::PastDue,
            'plan_slug' => $user->getAttribute('sub_plan_slug'),
            'plan_name' => $user->getAttribute('sub_plan_name'),
            'scheduled_plan' => $user->pending_plan,
            'scheduled_plan_name' => $user->getAttribute('pending_plan_name'),
            'subscribed_at' => $subscribedAt?->toIso8601String(),
            'duration_label' => $this->durationLabel($subscribedAt, $now),
            'trial_ends_at' => $user->trial_ends_at?->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'period_end_at' => $status->isCurrent() ? $periodEnd?->toIso8601String() : null,
            'gross_cents' => (int) $user->getAttribute('gross_cents'),
            'refund_cents' => (int) $user->getAttribute('refund_cents'),
            'fee_cents' => (int) $user->getAttribute('fee_cents'),
            'net_cents' => (int) $user->getAttribute('net_cents'),
            'outcome_cost' => (string) ($user->getAttribute('outcome_cost') ?? '0'),
            'last_paid_at' => $lastPaid?->toIso8601String(),
            'last_paid_cents' => $lastPaidCents === null ? null : (int) $lastPaidCents,
            'credit_balance' => bccomp($balance, '0', 8) > 0 ? $balance : '0',
            'last_ai_at' => $lastAi?->toIso8601String(),
        ];
    }

    private function status(User $user, CarbonImmutable $now): SubscriberStatus
    {
        $status = SubscriberStatus::fromState(
            $user->getAttribute('sub_stripe_status'),
            $this->date($user->getAttribute('sub_ends_at')),
            $now,
        );

        if ($status === SubscriberStatus::Ended && $user->trial_ends_at instanceof CarbonInterface && $user->trial_ends_at->greaterThan($now)) {
            return SubscriberStatus::Trial;
        }

        return $status;
    }

    /** A raw SQL datetime, or null, as a Carbon instance. */
    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    /** How long the account has been a subscriber, in whole months. */
    private function durationLabel(?CarbonImmutable $from, CarbonImmutable $now): ?string
    {
        if (! $from instanceof CarbonImmutable) {
            return null;
        }

        $months = (int) $from->diffInMonths($now);

        if ($months < 1) {
            return 'Under 1 month';
        }

        $years = intdiv($months, 12);
        $rest = $months % 12;

        return match (true) {
            $years > 0 && $rest > 0 => "{$years}y {$rest}m",
            $years > 0 => "{$years}y",
            default => "{$months}m",
        };
    }
}
