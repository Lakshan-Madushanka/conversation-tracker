<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Http\Resources\FinanceRiskResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Queries\FinanceRisk;
use App\Queries\FinanceStatement;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The finance risk list: learners whose AI use costs more than they paid, and
 * learners whose last day of use jumped far above their own ordinary day.
 */
final class AdminFinanceRiskController extends Controller
{
    public function __invoke(
        Request $request,
        FinanceRisk $risk,
        FinanceStatement $statement,
        RecordAudit $recordAudit,
    ): Response {
        Gate::authorize('viewAny', FinancialTransaction::class);

        /** @var User $admin */
        $admin = $request->user();

        $days = $request->integer('days', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;

        $now = CarbonImmutable::now();
        $from = $now->subDays($days - 1)->startOfDay();

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceReportViewed,
            actor: $admin,
            properties: ['report' => 'risk', 'days' => $days],
        );

        return Inertia::render('admin/FinanceRisk', (new FinanceRiskResource(
            negativeMargin: $risk->negativeMargin($from, $now),
            usageSpikes: $risk->usageSpikes($now),
            trialCost: $statement->trialCost($from, $now),
            from: $from,
            to: $now,
        ))->resolve());
    }
}
