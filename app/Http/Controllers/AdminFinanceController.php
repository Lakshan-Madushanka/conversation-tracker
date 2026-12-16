<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Http\Requests\FinanceRangeRequest;
use App\Http\Resources\FinanceDashboardResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Queries\FinanceOverview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The finance dashboard: income, outcome and net profit for a chosen calendar
 * range, plus recurring revenue, paying accounts and trial conversion.
 *
 * Opening the report is itself audited, because knowing who looked at the
 * installation's money is part of the trail. The figures come from the nightly
 * statement, not from a live sum, so this read never writes anything else.
 */
final class AdminFinanceController extends Controller
{
    public function __invoke(
        FinanceRangeRequest $request,
        FinanceOverview $overview,
        RecordAudit $recordAudit,
    ): Response {
        Gate::authorize('viewAny', FinancialTransaction::class);

        /** @var User $admin */
        $admin = $request->user();

        $range = $request->range();
        $now = CarbonImmutable::now();

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceReportViewed,
            actor: $admin,
            properties: [
                'report' => 'dashboard',
                'period' => $range->period->value,
                'from' => $range->from->toDateString(),
                'to' => $range->to->toDateString(),
            ],
        );

        return Inertia::render('admin/Finance', (new FinanceDashboardResource(
            totals: $overview->totals($range->from, $range->to),
            series: $overview->series($range, $now),
            subscriptions: $overview->subscriptions($range, $now),
            range: $range,
        ))->resolve());
    }
}
