<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Http\Resources\FinanceDashboardResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Queries\FinanceOverview;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The finance dashboard: income, outcome and net profit for a recent window,
 * plus recurring revenue, paying accounts and trial conversion.
 *
 * Opening the report is itself audited, because knowing who looked at the
 * installation's money is part of the trail. The figures come from the nightly
 * statement, not from a live sum, so this read never writes anything else.
 */
final class AdminFinanceController extends Controller
{
    public function __invoke(
        Request $request,
        FinanceOverview $overview,
        RecordAudit $recordAudit,
    ): Response {
        Gate::authorize('viewAny', FinancialTransaction::class);

        /** @var User $admin */
        $admin = $request->user();

        $period = $request->string('period')->toString();
        $period = in_array($period, ['day', 'week', 'month'], true) ? $period : 'day';

        $now = CarbonImmutable::now();

        $from = match ($period) {
            'week' => $now->subWeeks(7)->startOfWeek(),
            'month' => $now->subMonths(11)->startOfMonth(),
            default => $now->subDays(13)->startOfDay(),
        };

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceReportViewed,
            actor: $admin,
            properties: ['report' => 'dashboard', 'period' => $period],
        );

        return Inertia::render('admin/Finance', (new FinanceDashboardResource(
            totals: $overview->totals($from, $now),
            series: $overview->series($period, $now),
            subscriptions: $overview->subscriptions($now),
            period: $period,
            from: $from,
            to: $now,
        ))->resolve());
    }
}
