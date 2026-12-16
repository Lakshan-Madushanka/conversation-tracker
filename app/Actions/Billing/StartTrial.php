<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\BillingEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use App\Queries\PlanCatalogue;
use App\Support\EmailPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts the card-free trial exactly once per account.
 *
 * The decision is repeated inside a locked transaction so two quick clicks
 * cannot both read "unused" and start two trials. No Stripe subscription is
 * created: a non-null trial_ends_at is the generic trial Cashier reads. The
 * trial only exists while Premium is on sale, i.e. while some plan is active.
 */
final readonly class StartTrial
{
    public function __construct(
        private AcceptAgreement $agreements,
        private GrantTrialCredits $credits,
        private RecordAudit $recordAudit,
        private PlanCatalogue $catalogue,
    ) {}

    /**
     * @throws ValidationException when the account cannot start a trial
     */
    public function handle(User $user, ?string $ipAddress): void
    {
        $this->guard($user);

        DB::transaction(function () use ($user, $ipAddress): void {
            /** @var User $locked */
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            $this->guard($locked);

            $locked->forceFill([
                'trial_used_at' => now(),
                'trial_ends_at' => now()->addDays((int) config('billing.trial.days')),
            ])->save();

            $this->agreements->handle($locked, $ipAddress);

            $this->credits->handle($locked);

            $this->recordAudit->handle(
                actorType: AuditActorType::User,
                action: AuditAction::BillingTrialStarted,
                actor: $locked,
                subject: $locked,
                newValues: [
                    'trial_ends_at' => $locked->trial_ends_at?->toIso8601String(),
                    'credits' => (int) config('billing.trial.credits'),
                ],
            );
        });

        $user->refresh();

        $user->notify(new BillingNotice(
            event: BillingEvent::TrialStarted,
            endsAt: $user->trial_ends_at,
            credits: (int) config('billing.trial.credits'),
        ));
    }

    /**
     * @throws ValidationException
     */
    private function guard(User $user): void
    {
        if (! $this->catalogue->offered()) {
            throw ValidationException::withMessages([
                'trial' => 'Premium is not available right now.',
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'trial' => 'Confirm your email address before starting the trial.',
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'trial' => 'This account cannot start a trial.',
            ]);
        }

        if ($user->subscribed('default')) {
            throw ValidationException::withMessages([
                'trial' => 'You already have a subscription.',
            ]);
        }

        if ($user->hasUsedTrial()) {
            throw ValidationException::withMessages([
                'trial' => 'The free trial can only be used once per account.',
            ]);
        }

        if (EmailPolicy::isDisposableDomain($user->email)) {
            throw ValidationException::withMessages([
                'trial' => 'The free trial is not available for this email address.',
            ]);
        }
    }
}
