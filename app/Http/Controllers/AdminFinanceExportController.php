<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\AiModel;
use App\Models\DailyFinancial;
use App\Models\FinancialTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The finance CSV downloads: the transaction ledger and the daily summaries,
 * for the range the admin chose.
 *
 * A download is audited like a report view, because a file leaves the
 * installation and its contents are the installation's money. Cells are made
 * spreadsheet-safe so a reference or reason can never start a formula.
 */
final class AdminFinanceExportController extends Controller
{
    public function transactions(Request $request, RecordAudit $recordAudit): StreamedResponse
    {
        Gate::authorize('export', FinancialTransaction::class);

        [$from, $to] = $this->range($request);

        $rows = FinancialTransaction::query()
            ->whereBetween('occurred_at', [$from, $to])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        $this->audit($request, $recordAudit, 'transactions', $from, $to);

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'id', 'occurred_at', 'type', 'direction', 'amount_cents', 'currency',
                'plan', 'user_id', 'reference', 'meta',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, $this->safe([
                    $row->id,
                    $row->occurred_at->toIso8601String(),
                    $row->type->value,
                    $row->direction->value,
                    $row->amount_cents,
                    $row->currency,
                    $row->plan,
                    $row->user_id,
                    $row->stripe_ref,
                    $row->meta === null ? null : json_encode($row->meta),
                ]));
            }

            fclose($handle);
        }, $this->filename('financial-transactions', $from, $to), ['Content-Type' => 'text/csv']);
    }

    public function daily(Request $request, RecordAudit $recordAudit): StreamedResponse
    {
        Gate::authorize('export', FinancialTransaction::class);

        [$from, $to] = $this->range($request);

        $rows = DailyFinancial::query()
            ->with('aiModel')
            ->betweenDates($from, $to)
            ->orderBy('date')
            ->orderBy('plan')
            ->orderBy('feature')
            ->get();

        $this->audit($request, $recordAudit, 'daily', $from, $to);

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'date', 'plan', 'feature', 'provider', 'model', 'income_cents',
                'ai_cost_cents', 'platform_charge_cents', 'stripe_fee_cents',
                'refund_cents', 'trial_ai_cost_cents', 'credits_granted',
                'credits_used', 'credits_expired',
            ]);

            foreach ($rows as $row) {
                /** @var AiModel|null $model */
                $model = $row->aiModel;

                fputcsv($handle, $this->safe([
                    $row->date->toDateString(),
                    $row->plan,
                    $row->feature,
                    $model?->provider,
                    $model?->model,
                    $row->income_cents,
                    $row->ai_cost_cents,
                    $row->platform_charge_cents,
                    $row->stripe_fee_cents,
                    $row->refund_cents,
                    $row->trial_ai_cost_cents,
                    $row->credits_granted,
                    $row->credits_used,
                    $row->credits_expired,
                ]));
            }

            fclose($handle);
        }, $this->filename('daily-financials', $from, $to), ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(Request $request): array
    {
        $to = ($this->date($request->query('to')) ?? CarbonImmutable::now())->endOfDay();
        $from = $this->date($request->query('from')) ?? $to->subDays(30)->startOfDay();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        // Ten years matches the widest range the dashboard picker offers and
        // keeps a download bounded without silently shortening a valid range.
        $floor = $to->subYears(10)->startOfDay();

        if ($from->lessThan($floor)) {
            $from = $floor;
        }

        return [$from, $to];
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function audit(
        Request $request,
        RecordAudit $recordAudit,
        string $type,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): void {
        /** @var User $admin */
        $admin = $request->user();

        $recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::FinanceExportDownloaded,
            actor: $admin,
            properties: [
                'export' => $type,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
        );
    }

    private function filename(string $prefix, CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $prefix.'-'.$from->toDateString().'-to-'.$to->toDateString().'.csv';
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
