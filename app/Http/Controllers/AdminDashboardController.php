<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\SubscriberPeriod;
use App\Http\Resources\AdminDashboardResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Queries\AdminDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin overview landing page: finance pulse, attention queue, recent
 * change activity and the newest accounts.
 *
 * It asks the finance-view policy like the other money screens and records one
 * report view audit row. The row is a view, so the overview's own activity
 * feed leaves it out while the Audit log keeps it. No other write happens on
 * this read path.
 */
final class AdminDashboardController extends Controller
{
    public function __invoke(
        Request $request,
        AdminDashboard $dashboard,
        RecordAudit $recordAudit,
    ): Response {
        Gate::authorize('viewAny', FinancialTransaction::class);

        /** @var User $admin */
        $admin = $request->user();

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceReportViewed,
            actor: $admin,
            properties: ['report' => 'admin_dashboard', 'window' => SubscriberPeriod::Last30->value],
        );

        return Inertia::render('admin/Dashboard', (new AdminDashboardResource(
            $dashboard->snapshot(CarbonImmutable::now()),
        ))->resolve());
    }
}
