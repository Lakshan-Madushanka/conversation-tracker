<?php

declare(strict_types=1);

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The audit viewer: only an active admin may read the trail, and the filters
 * narrow the page without making the address or the props disagree.
 */
it('refuses a guest and a learner the audit viewer', function (): void {
    asGuest();

    $this->get(route('admin.auditLog.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('admin.auditLog.index'))
        ->assertForbidden();
});

it('refuses a suspended admin the audit viewer', function (): void {
    $this->actingAs(User::factory()->admin()->suspended()->create())
        ->get(route('admin.auditLog.index'))
        ->assertForbidden();
});

it('opens the trail with its filter choices', function (): void {
    $admin = User::factory()->admin()->create();

    app(RecordAudit::class)->handle(
        actorType: AuditActorType::Admin,
        action: AuditAction::AdminLogin,
        actor: $admin,
    );

    $this->actingAs($admin)
        ->get(route('admin.auditLog.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/AuditLog')
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'admin.login')
            ->where('logs.data.0.label', 'Admin signed in')
            ->where('logs.data.0.actor_type', 'admin')
            ->where('logs.data.0.actor', $admin->name)
            ->has('filters')
            ->where('filters.q', '')
            ->has('actors')
            ->has('actions')
            ->has('subjects')
        );
});

it('narrows by actor, action and a date range', function (): void {
    $admin = User::factory()->admin()->create();

    app(RecordAudit::class)->handle(
        actorType: AuditActorType::Admin,
        action: AuditAction::AdminLogin,
        actor: $admin,
    );

    app(RecordAudit::class)->handle(
        actorType: AuditActorType::System,
        action: AuditAction::AiPricingSync,
    );

    $this->actingAs($admin)
        ->get(route('admin.auditLog.index', [
            'actor' => 'system',
            'action' => 'ai.pricing.sync',
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'ai.pricing.sync')
            ->where('logs.data.0.actor_type', 'system')
            ->where('logs.data.0.actor', null)
            ->where('filters.actor', 'system')
            ->where('filters.action', 'ai.pricing.sync')
        );

    $this->actingAs($admin)
        ->get(route('admin.auditLog.index', ['q' => 'Pricing']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'ai.pricing.sync')
        );
});

it('names no person once their account has been purged', function (): void {
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create(['name' => 'Removed Learner']);

    AuditLog::factory()->create([
        'causer_type' => User::class,
        'causer_id' => $learner->id,
        'event' => 'billing.credit.granted',
        'description' => 'Credits granted',
    ]);

    DB::table('users')->where('id', $learner->id)->delete();

    $this->actingAs($admin)
        ->get(route('admin.auditLog.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.actor', null)
        );
});
