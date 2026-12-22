<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\SubscriberDuration;
use App\Enums\SubscriberPeriod;
use App\Enums\SubscriberSort;
use App\Enums\SubscriberStatusFilter;
use App\Http\Requests\Admin\AdminSubscribersRequest;
use App\Http\Resources\AdminSubscriberResource;
use App\Http\Resources\SubscriberDetailResource;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Queries\AdminSubscribers;
use App\Queries\SubscriberDetail;
use App\Queries\SubscribersOverview;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The subscribers directory: who is subscribed, on what plan, for how long,
 * and what they have netted the product.
 *
 * Every figure is read from the local billing tables, and the page shows
 * identity and billing only — no sessions, notebooks or progress. The screen
 * is gated and audited like the other finance reports, and the export carries
 * exactly the rows the current filters match.
 */
final class AdminSubscribersController extends Controller
{
    /**
     * One page of the directory with its filters, summary cards and options.
     */
    public function __invoke(
        AdminSubscribersRequest $request,
        AdminSubscribers $subscribers,
        SubscribersOverview $overview,
        RecordAudit $recordAudit,
    ): Response {
        Gate::authorize('viewAny', FinancialTransaction::class);

        $filters = $request->filters();
        $now = CarbonImmutable::now();
        [$from, $to] = $filters->range($now);

        /** @var LengthAwarePaginator<int, array<string, mixed>> $paginator */
        $paginator = $subscribers
            ->paginate($filters, $now)
            ->through(fn (User $user): array => (new AdminSubscriberResource($user))->resolve());

        /** @var User $admin */
        $admin = $request->user();

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceSubscribersViewed,
            actor: $admin,
            properties: $filters->toArray(),
        );

        return Inertia::render('admin/Subscribers', [
            'subscribers' => $paginator,
            'filters' => $filters->toArray(),
            'summary' => $overview->summary($now, $from, $to),
            'status_options' => SubscriberStatusFilter::options(),
            'period_options' => SubscriberPeriod::options(),
            'duration_options' => SubscriberDuration::options(),
            'sort_options' => SubscriberSort::options(),
        ]);
    }

    /**
     * The detail dialog's payload: the account's billing record as JSON, read
     * with the same gate but without the directory's filters.
     */
    public function show(
        Request $request,
        User $account,
        SubscriberDetail $detail,
    ): JsonResponse {
        Gate::authorize('viewAny', FinancialTransaction::class);

        return (new SubscriberDetailResource(
            $account,
            $detail->for($account, CarbonImmutable::now()),
        ))->toResponse($request);
    }

    /**
     * The directory as CSV: every row the current filters match, in the chosen
     * order, with the same spreadsheet-safe cells the finance exports use.
     */
    public function export(
        AdminSubscribersRequest $request,
        AdminSubscribers $subscribers,
        RecordAudit $recordAudit,
    ): StreamedResponse {
        Gate::authorize('export', FinancialTransaction::class);

        $filters = $request->filters();
        $rows = $subscribers
            ->rows($filters, CarbonImmutable::now())
            ->map(fn (User $user): array => (new AdminSubscriberResource($user))->resolve());

        /** @var User $admin */
        $admin = $request->user();

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceSubscribersExported,
            actor: $admin,
            properties: $filters->toArray(),
        );

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'name', 'email', 'status', 'plan', 'scheduled_plan', 'subscribed_at',
                'gross_cents', 'refund_cents', 'fee_cents', 'net_cents', 'outcome_cents',
                'last_paid_at', 'last_paid_cents', 'credit_balance', 'last_ai_at',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, $this->safe([
                    $row['name'],
                    $row['email'],
                    $row['status_label'],
                    $row['plan_name'],
                    $row['scheduled_plan_name'],
                    $row['subscribed_at'],
                    $row['gross_cents'],
                    $row['refund_cents'],
                    $row['fee_cents'],
                    $row['net_cents'],
                    $row['outcome_cents'],
                    $row['last_paid_at'],
                    $row['last_paid_cents'],
                    $row['credit_balance'],
                    $row['last_ai_at'],
                ]));
            }

            fclose($handle);
        }, 'subscribers-'.CarbonImmutable::now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  array<int, mixed>  $row
     * @return list<string|null>
     */
    private function safe(array $row): array
    {
        return array_values(array_map(function (mixed $value): ?string {
            if ($value === null) {
                return null;
            }

            $text = is_scalar($value) ? (string) $value : (string) json_encode($value);

            return preg_match('/^[=+\-@]/', $text) === 1 ? "'".$text : $text;
        }, $row));
    }
}
