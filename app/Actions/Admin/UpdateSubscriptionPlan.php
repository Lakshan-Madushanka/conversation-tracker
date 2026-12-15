<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Queries\PlanCatalogue;
use Illuminate\Validation\ValidationException;

/**
 * Applies an admin's edits to a plan and its ordered feature list.
 *
 * The slug is the stable handle and never moves. While any subscriber is
 * inside the seven-day window before their next renewal the whole edit is
 * refused: the notice rules treat name and price changes as one event, and a
 * half-editable plan would only confuse the admin about what was disclosed.
 */
final readonly class UpdateSubscriptionPlan
{
    public function __construct(
        private PlanCatalogue $catalogue,
        private RecordAudit $recordAudit,
    ) {}

    /**
     * @param  array{name: string, label: string|null, price_cents: int, credits: int, credit_value: string, description: string|null, stripe_price_id: string|null}  $attributes
     * @param  list<string>  $features
     *
     * @throws ValidationException when the seven-day window is open
     */
    public function handle(User $actor, SubscriptionPlan $plan, array $attributes, array $features): void
    {
        if (! $this->catalogue->isEditable($plan)) {
            throw ValidationException::withMessages([
                'name' => 'Subscribers renew within '.PlanCatalogue::EDIT_WINDOW_DAYS
                    .' days. Edits open once that window passes.',
            ]);
        }

        $old = [
            'name' => $plan->name,
            'label' => $plan->label,
            'price_cents' => $plan->price_cents,
            'credits' => $plan->credits,
            'credit_value' => $plan->credit_value,
            'description' => $plan->description,
            'stripe_price_id' => $plan->stripe_price_id,
            'features' => $plan->features()->pluck('body')->all(),
        ];

        $plan->fill($attributes)->save();

        $plan->features()->delete();

        foreach ($features as $index => $body) {
            PlanFeature::query()->create([
                'subscription_plan_id' => $plan->getKey(),
                'body' => $body,
                'sort_order' => $index,
            ]);
        }

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AdminPlanUpdated,
            actor: $actor,
            subject: $plan,
            oldValues: $old,
            newValues: [...$attributes, 'features' => $features],
        );
    }
}
