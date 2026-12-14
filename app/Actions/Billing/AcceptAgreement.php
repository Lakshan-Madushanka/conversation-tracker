<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\User;
use App\Models\UserAgreement;

/**
 * Records that the learner accepted the current agreement.
 *
 * The version, moment and address are written once per version. Accepting the
 * same version again changes nothing, so a double submit or a retry cannot
 * rewrite the original acceptance. Only a new acceptance is audited.
 */
final readonly class AcceptAgreement
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function handle(User $user, ?string $ipAddress): UserAgreement
    {
        $agreement = $user->agreements()->firstOrCreate(
            ['agreement_version' => (string) config('billing.agreement_version')],
            [
                'accepted_at' => now(),
                'ip_address' => $ipAddress,
            ],
        );

        if ($agreement->wasRecentlyCreated) {
            $this->recordAudit->handle(
                actorType: AuditActorType::User,
                action: AuditAction::AgreementAccepted,
                actor: $user,
                subject: $agreement,
                newValues: [
                    'agreement_version' => $agreement->agreement_version,
                    'accepted_at' => $agreement->accepted_at->toIso8601String(),
                    'ip_address' => $agreement->ip_address,
                ],
            );
        }

        return $agreement;
    }
}
