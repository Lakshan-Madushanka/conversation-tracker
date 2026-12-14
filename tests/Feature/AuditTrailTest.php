<?php

declare(strict_types=1);

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\AiModel;
use App\Models\AuditLog;
use App\Models\User;
use Spatie\Activitylog\Actions\CleanActivityLogAction;

it('records one append-only row through the audit action', function (): void {
    $admin = User::factory()->admin()->create();
    $subject = AiModel::factory()->gemini()->create();

    $log = app(RecordAudit::class)->handle(
        actorType: AuditActorType::Admin,
        action: AuditAction::AiModelActivated,
        actor: $admin,
        subject: $subject,
        oldValues: ['is_active' => false],
        newValues: ['is_active' => true],
        properties: ['reason' => 'manual'],
    );

    expect($log->log_name)->toBe('admin')
        ->and($log->description)->toBe('AI model activated')
        ->and($log->event)->toBe('ai.model.activated')
        ->and($log->actor_type)->toBe(AuditActorType::Admin)
        ->and($log->causer_type)->toBe(User::class)
        ->and($log->causer_id)->toBe($admin->id)
        ->and($log->subject_type)->toBe($subject->getMorphClass())
        ->and($log->subject_id)->toBe($subject->id)
        ->and($log->attribute_changes['old'])->toBe(['is_active' => false])
        ->and($log->attribute_changes['attributes'])->toBe(['is_active' => true])
        ->and($log->properties['reason'])->toBe('manual');
});

it('records system and stripe events without a causer', function (AuditActorType $actorType): void {
    $log = app(RecordAudit::class)->handle(
        actorType: $actorType,
        action: AuditAction::AiPricingSync,
        newValues: ['version' => 'test-1'],
    );

    expect($log->actor_type)->toBe($actorType)
        ->and($log->causer_type)->toBeNull()
        ->and($log->causer_id)->toBeNull();
})->with([
    'system' => [AuditActorType::System],
    'stripe' => [AuditActorType::Stripe],
]);

it('refuses every update and delete of an audit row', function (): void {
    $log = AuditLog::factory()->create();

    expect(fn () => $log->update(['description' => 'changed']))
        ->toThrow(LogicException::class, 'Audit rows are append-only.');

    expect(fn () => $log->delete())
        ->toThrow(LogicException::class, 'Audit rows are append-only.');

    expect(fn () => AuditLog::query()->delete())
        ->toThrow(LogicException::class, 'Audit rows are append-only.');

    expect(fn () => AuditLog::query()->update(['description' => 'changed']))
        ->toThrow(LogicException::class, 'Audit rows are append-only.');

    expect(AuditLog::query()->whereKey($log->id)->value('description'))->not->toBe('changed');
});

it('refuses the package clean command through the guarded builder', function (): void {
    expect(fn () => app(CleanActivityLogAction::class)->execute(1))
        ->toThrow(LogicException::class, 'Audit rows are append-only.');

    expect(AuditLog::query()->count())->toBe(0);
});

it('keeps the declared retention in step with billing', function (): void {
    expect(config('activitylog.activity_model'))->toBe(AuditLog::class)
        ->and(config('activitylog.clean_after_days'))->toBe((int) config('billing.retention_years') * 365)
        ->and(config('activitylog.enabled'))->toBeTrue();
});
