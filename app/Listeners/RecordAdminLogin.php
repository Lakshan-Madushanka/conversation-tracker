<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Appends one audit row each time an admin signs in.
 *
 * A learner's sign-in is not audited: only the account-level tools are
 * sensitive. The row names the guard and whether the session was remembered,
 * so a suspicious session can be told apart from an ordinary password sign-in.
 */
final readonly class RecordAdminLogin
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || ! $user->role->isAdmin()) {
            return;
        }

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AdminLogin,
            actor: $user,
            subject: $user,
            newValues: [
                'guard' => $event->guard,
                'remember' => $event->remember,
            ],
        );
    }
}
