<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { DownloadIcon, TrendingUpIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import FinanceRangePicker from '@/components/finance/FinanceRangePicker.vue';
import TrialAcquisitionCost from '@/components/finance/TrialAcquisitionCost.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    formatCurrency,
    formatDollarCurrency,
    formatPercent,
} from '@/lib/format';
import { index as financeIndex } from '@/routes/admin/finance';
import {
    daily as dailyExport,
    transactions as transactionsExport,
} from '@/routes/admin/finance/exports';
import type {
    FinanceDashboard,
    FinancePeriod,
    FinanceSelection,
    FinanceSeriesPoint,
} from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<FinanceDashboard>();

const periods: ReadonlyArray<{ value: FinancePeriod; label: string }> = [
    { value: 'day', label: 'By day' },
    { value: 'week', label: 'By week' },
    { value: 'month', label: 'By month' },
];

const exportLabels: Record<FinancePeriod, string> = {
    day: 'Daily CSV',
    week: 'Weekly CSV',
    month: 'Monthly CSV',
};

const exportLabel = computed(() => exportLabels[props.period]);

const maxIncome = computed(() =>
    Math.max(1, ...props.series.map((point) => point.income_cents)),
);

const dateFormat = new Intl.DateTimeFormat(undefined, {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

function formatIsoDate(value: string): string {
    const parts = value.split('-').map(Number);

    if (parts.length !== 3 || parts.some(Number.isNaN)) {
        return value;
    }

    return dateFormat.format(
        new Date(Date.UTC(parts[0], parts[1] - 1, parts[2])),
    );
}

const asOfLabel = computed(() => formatIsoDate(props.subscriptions.as_of));

const historyNote = computed<string | null>(() => {
    const historyStartsAt = props.subscriptions.history_starts_at;

    if (historyStartsAt === null) {
        return 'Subscription history begins with the first nightly aggregation.';
    }

    if (props.subscriptions.as_of < historyStartsAt) {
        return `Subscription history begins ${formatIsoDate(historyStartsAt)}.`;
    }

    return null;
});

function changeRange(selection: FinanceSelection): void {
    const query: Record<string, string> = { period: props.period };

    if ('month' in selection) {
        query.month = selection.month;
    } else if ('from_month' in selection) {
        query.from_month = selection.from_month;
        query.to_month = selection.to_month;
    } else {
        query.from_year = selection.from_year;
        query.to_year = selection.to_year;
    }

    router.get(
        financeIndex.url({ query }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function barWidth(point: FinanceSeriesPoint): string {
    return `${Math.max(0, Math.round((point.income_cents / maxIncome.value) * 100))}%`;
}

function money(cents: number): string {
    return formatCurrency(cents, props.currency);
}
</script>

<template>
    <div>
        <Head title="Finance">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Finance"
            description="Income, outcome and net profit, plus the subscription measures behind them."
        >
            <template #actions>
                <Button as-child variant="outline">
                    <a
                        :href="
                            transactionsExport.url({
                                query: { from: range.from, to: range.to },
                            })
                        "
                    >
                        <DownloadIcon aria-hidden="true" />
                        Transactions CSV
                    </a>
                </Button>
                <Button as-child variant="outline">
                    <a
                        :href="
                            dailyExport.url({
                                query: { from: range.from, to: range.to },
                            })
                        "
                    >
                        <DownloadIcon aria-hidden="true" />
                        {{ exportLabel }}
                    </a>
                </Button>
            </template>
        </PageHeader>

        <div
            class="mb-4 flex flex-col gap-3 md:flex-row md:flex-wrap md:items-end md:justify-between"
        >
            <nav
                class="inline-flex flex-wrap gap-2 self-start rounded-xl border bg-card p-1 md:self-auto"
                aria-label="Reporting granularity"
            >
                <Button
                    v-for="period in periods"
                    :key="period.value"
                    as-child
                    :variant="
                        period.value === props.period ? 'default' : 'ghost'
                    "
                    size="sm"
                >
                    <Link
                        :href="
                            financeIndex.url({
                                query: { period: period.value },
                            })
                        "
                        preserve-scroll
                        :aria-current="
                            period.value === props.period ? 'page' : undefined
                        "
                    >
                        {{ period.label }}
                    </Link>
                </Button>
            </nav>

            <FinanceRangePicker
                :period="props.period"
                :selection="props.selection"
                @change="changeRange"
            />
        </div>

        <p class="mb-4 text-sm text-muted-foreground">
            {{ props.range.label }}
        </p>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <Card>
                <CardHeader>
                    <CardTitle>Income</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ money(props.totals.income_cents) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Subscription accrual plus top-ups
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Outcome</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{
                            formatDollarCurrency(
                                props.totals.outcome_dollars,
                                props.currency,
                            )
                        }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        AI cost
                        {{
                            formatDollarCurrency(
                                props.totals.ai_cost_dollars,
                                props.currency,
                            )
                        }}, fees {{ money(props.totals.stripe_fee_cents) }},
                        refunds
                        {{ money(props.totals.refund_cents) }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Net profit</CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        class="text-2xl font-semibold tabular-nums"
                        :class="
                            props.totals.net_cents < 0
                                ? 'text-destructive'
                                : undefined
                        "
                    >
                        {{
                            formatDollarCurrency(
                                props.totals.net_dollars,
                                props.currency,
                            )
                        }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>MRR</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ money(props.subscriptions.mrr_cents) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ props.subscriptions.active_subscribers }} active
                        subscribers, {{ props.subscriptions.on_trial }} on trial
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        As of {{ asOfLabel }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <div class="mt-4">
            <TrialAcquisitionCost
                :cents="props.totals.trial_ai_cost_cents"
                :dollars="props.totals.trial_ai_cost_dollars"
                :credits="props.totals.trial_credits_used"
                :currency="props.currency"
            />
            <p class="mt-2 text-xs text-muted-foreground">
                Income and fees use nightly statements. Today’s AI cost updates
                when you refresh this report.
            </p>
        </div>

        <Card class="mt-4">
            <CardHeader>
                <CardTitle>Trial to paid</CardTitle>
            </CardHeader>
            <CardContent>
                <div class="flex flex-wrap gap-x-8 gap-y-2">
                    <p>
                        <span class="text-2xl font-semibold tabular-nums">{{
                            props.subscriptions.trials_started
                        }}</span>
                        <span class="ml-2 text-sm text-muted-foreground"
                            >trials started</span
                        >
                    </p>
                    <p>
                        <span class="text-2xl font-semibold tabular-nums">{{
                            props.subscriptions.trials_converted
                        }}</span>
                        <span class="ml-2 text-sm text-muted-foreground"
                            >converted</span
                        >
                    </p>
                    <p>
                        <span class="text-2xl font-semibold tabular-nums">{{
                            formatPercent(props.subscriptions.conversion_rate)
                        }}</span>
                        <span class="ml-2 text-sm text-muted-foreground"
                            >conversion rate</span
                        >
                    </p>
                </div>
                <p class="mt-3 text-xs text-muted-foreground">
                    Trials started and converted within {{ props.range.label }}.
                </p>
                <p
                    v-if="historyNote"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    {{ historyNote }}
                </p>
            </CardContent>
        </Card>

        <h2 class="mt-6 mb-2 text-lg font-semibold">Trend</h2>

        <EmptyState
            v-if="props.series.length === 0"
            title="No statement days yet"
            description="The nightly aggregation writes the first figures the morning after the app is used."
            :icon="TrendingUpIcon"
        />

        <div v-else class="overflow-x-auto rounded-xl border bg-card">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ props.trend_label }}</TableHead>
                        <TableHead>Income</TableHead>
                        <TableHead>Outcome</TableHead>
                        <TableHead>Trial AI cost</TableHead>
                        <TableHead>Net</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="point in props.series" :key="point.key">
                        <TableCell class="font-medium">
                            {{ point.label }}
                        </TableCell>
                        <TableCell>
                            <div class="flex items-center gap-2">
                                <div
                                    class="h-2 w-24 overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full bg-primary"
                                        :style="{ width: barWidth(point) }"
                                    />
                                </div>
                                <span class="tabular-nums">{{
                                    money(point.income_cents)
                                }}</span>
                            </div>
                        </TableCell>
                        <TableCell class="tabular-nums">
                            {{
                                formatDollarCurrency(
                                    point.outcome_dollars,
                                    props.currency,
                                )
                            }}
                        </TableCell>
                        <TableCell class="tabular-nums">
                            {{
                                formatDollarCurrency(
                                    point.trial_ai_cost_dollars,
                                    props.currency,
                                )
                            }}
                        </TableCell>
                        <TableCell
                            class="tabular-nums"
                            :class="
                                point.net_cents < 0
                                    ? 'text-destructive'
                                    : undefined
                            "
                        >
                            {{
                                formatDollarCurrency(
                                    point.net_dollars,
                                    props.currency,
                                )
                            }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
