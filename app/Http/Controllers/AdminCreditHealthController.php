<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Admin\AdjustLearnerCredits;
use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Http\Requests\Admin\AdjustLearnerCreditsRequest;
use App\Http\Resources\CreditHealthResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Queries\CreditHealth;
use App\Queries\FinanceStatement;
use App\Support\NumericString;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Credit health: granted, drawn and expired credits, the live balance and the
 * top-up revenue. The same screen carries the admin's manual adjustment form,
 * because that is the place an operator notices a balance that needs a reason.
 */
final class AdminCreditHealthController extends Controller
{
    public function __invoke(
        Request $request,
        CreditHealth $health,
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
            properties: ['report' => 'credit_health', 'days' => $days],
        );

        return Inertia::render('admin/CreditHealth', (new CreditHealthResource(
            summary: $health->summary($from, $to),
            trialCost: $statement->trialCost($from, $to),
            from: $from,
            to: $to,
        ))->resolve() + [
            'status' => session('status'),
        ]);
    }

    public function adjust(
        AdjustLearnerCreditsRequest $request,
        AdjustLearnerCredits $adjustLearnerCredits,
    ): RedirectResponse {
        Gate::authorize('adjustCredits', FinancialTransaction::class);

        /** @var User $admin */
        $admin = $request->user();

        /** @var User $learner */
        $learner = User::query()
            ->where('email', $request->string('email')->trim()->toString())
            ->firstOrFail();

        $adjustLearnerCredits->handle(
            actor: $admin,
            learner: $learner,
            credits: NumericString::of($request->string('credits')->toString()),
            reason: $request->string('reason')->trim()->toString(),
        );

        return back()->with('status', 'The adjustment is recorded on '.$learner->email.'\'s ledger.');
    }
}
