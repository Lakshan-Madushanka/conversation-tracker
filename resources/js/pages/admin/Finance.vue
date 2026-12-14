<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { DownloadIcon, TrendingUpIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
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
import { formatCurrency, formatPercent } from '@/lib/format';
import { index as financeIndex } from '@/routes/admin/finance';
import {
    daily as dailyExport,
    transactions as transactionsExport,
} from '@/routes/admin/finance/exports';
import type { FinanceDashboard, FinanceSeriesPoint } from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<FinanceDashboard>();

const periods = [
    { value: 'day', label: 'By day' },
    { value: 'week', label: 'By week' },
    { value: 'month', label: 'By month' },
] as const;

const maxIncome = computed(() =>
    Math.max(1, ...props.series.map((point) => point.income_cents)),
);

const rangeLabel = computed(() => `${props.range.from} to ${props.range.to}`);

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
                        Daily CSV
                    </a>
                </Button>
            </template>
        </PageHeader>

        <nav
            class="mb-4 inline-flex flex-wrap gap-2 rounded-xl border bg-card p-1"
            aria-label="Reporting period"
        >
            <Button
                v-for="period in periods"
                :key="period.value"
                as-child
                :variant="period.value === props.period ? 'default' : 'ghost'"
                size="sm"
            >
                <Link
                    :href="
                        financeIndex.url({ query: { period: period.value } })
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

        <p class="mb-4 text-sm text-muted-foreground">
            {{ rangeLabel }}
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
                        {{ money(props.totals.outcome_cents) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        AI cost {{ money(props.totals.ai_cost_cents) }}, fees
                        {{ money(props.totals.stripe_fee_cents) }}, refunds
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
                        {{ money(props.totals.net_cents) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Trial AI cost
                        {{ money(props.totals.trial_ai_cost_cents) }}
                        is acquisition, not counted here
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
                </CardContent>
            </Card>
        </div>

        <Card class="mt-4">
            <CardHeader>
                <CardTitle>Trial to paid</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-x-8 gap-y-2">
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
                        <TableHead>{{
                            props.period === 'month' ? 'Month' : 'Day'
                        }}</TableHead>
                        <TableHead>Income</TableHead>
                        <TableHead>Outcome</TableHead>
                        <TableHead>Net</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="point in props.series" :key="point.label">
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
                            {{ money(point.outcome_cents) }}
                        </TableCell>
                        <TableCell
                            class="tabular-nums"
                            :class="
                                point.net_cents < 0
                                    ? 'text-destructive'
                                    : undefined
                            "
                        >
                            {{ money(point.net_cents) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
