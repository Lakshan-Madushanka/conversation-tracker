<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Http\Resources\FinanceMarginResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Queries\FinanceMargin;
use App\Queries\FinanceStatement;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The margin breakdown by plan, feature, model and provider.
 *
 * The window is chosen from a handful of whole-day presets, so the report and
 * the address agree about the range and a hand-edited query cannot ask for an
 * unbounded scan.
 */
final class AdminFinanceMarginController extends Controller
{
    public function __invoke(
        Request $request,
        FinanceMargin $margin,
        FinanceStatement $statement,
        RecordAudit $recordAudit,
    ): Response {
        Gate::authorize('viewAny', FinancialTransaction::class);

        /** @var User $admin */
        $admin = $request->user();

        $days = $request->integer('days', 30);
        $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;

        $to = CarbonImmutable::now();
        $from = $to->subDays($days - 1)->startOfDay();

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceReportViewed,
            actor: $admin,
            properties: ['report' => 'margin', 'days' => $days],
        );

        return Inertia::render('admin/FinanceMargin', (new FinanceMarginResource(
            byPlan: $margin->byPlan($from, $to),
            byFeature: $margin->byFeature($from, $to),
            byModel: $margin->byModel($from, $to),
            byProvider: $margin->byProvider($from, $to),
            trialCost: $statement->trialCost($from, $to),
            from: $from,
            to: $to,
        ))->resolve());
    }
}
