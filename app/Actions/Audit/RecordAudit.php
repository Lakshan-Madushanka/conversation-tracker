<?php

declare(strict_types=1);

namespace App\Actions\Audit;

use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The one door every audit row is written through.
 *
 * spatie/laravel-activitylog supplies the writer and the storage schema; this
 * action decides who acted, which stable event name is stored, what changed
 * and which request details belong on the row. Rows are append-only: nothing
 * in the app updates or deletes an AuditLog.
 */
final readonly class RecordAudit
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $properties
     */
    public function handle(
        AuditActorType $actorType,
        AuditAction $action,
        ?User $actor = null,
        ?Model $subject = null,
        array $oldValues = [],
        array $newValues = [],
        array $properties = [],
    ): AuditLog {
        $logger = activity($action->channel())
            ->event($action->value)
            ->withChanges(['old' => $oldValues, 'attributes' => $newValues])
            ->withProperties(array_merge($this->requestContext(), $properties));

        // A human actor is linked through the package's causer morph. System
        // and Stripe rows have no account, so they must opt out explicitly:
        // the package would otherwise attach whoever is signed in.
        if ($actor instanceof User) {
            $logger->causedBy($actor);
        } else {
            $logger->causedByAnonymous();
        }

        if ($subject instanceof Model) {
            $logger->performedOn($subject);
        }

        // actor_type is the app's own column: the package's causer cannot
        // distinguish a learner from an admin, or a job from Stripe.
        $logger->tap(static function (AuditLog $activity) use ($actorType): void {
            $activity->actor_type = $actorType;
        });

        $row = $logger->log($action->label());

        if (! $row instanceof AuditLog) {
            throw new LogicException('Audit logging is disabled, so the action was not recorded.');
        }

        return $row;
    }

    /**
     * @return array<string, string|null>
     */
    private function requestContext(): array
    {
        // In a console or queue context the helper still returns a request,
        // but it carries no client details, so both reads stay null there.
        $request = request();

        return [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ];
    }
}
