<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\PlanFeature;
use App\Models\User;

/**
 * Replaces the shared benefits every plan card sits on.
 *
 * The learner sees these in exactly the saved order, so the whole list is
 * rewritten in one go rather than patched row by row.
 */
final readonly class UpdateCommonBenefits
{
    public function __construct(private RecordAudit $recordAudit) {}

    /**
     * @param  list<string>  $bodies
     */
    public function handle(User $actor, array $bodies): void
    {
        $old = PlanFeature::query()->common()->pluck('body')->all();

        PlanFeature::query()->whereNull('subscription_plan_id')->delete();

        foreach ($bodies as $index => $body) {
            PlanFeature::query()->create([
                'subscription_plan_id' => null,
                'body' => $body,
                'sort_order' => $index,
            ]);
        }

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AdminPlanCommonBenefitsUpdated,
            actor: $actor,
            oldValues: ['features' => $old],
            newValues: ['features' => $bodies],
        );
    }
}
