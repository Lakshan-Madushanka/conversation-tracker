<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ShieldAlertIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import TrialAcquisitionCost from '@/components/finance/TrialAcquisitionCost.vue';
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
import { formatCredits, formatCurrency } from '@/lib/format';
import { risk as financeRisk } from '@/routes/admin/finance';
import type { FinanceRisk } from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<FinanceRisk>();

const ranges = [
    { days: 7, label: '7 days' },
    { days: 30, label: '30 days' },
    { days: 90, label: '90 days' },
] as const;

const activeDays = (() => {
    const from = new Date(`${props.range.from}T00:00:00`);
    const to = new Date(`${props.range.to}T00:00:00`);

    return Math.round((to.getTime() - from.getTime()) / 86_400_000) + 1;
})();

function money(cents: number): string {
    return formatCurrency(cents, props.currency);
}
</script>

<template>
    <div>
        <Head title="Finance risk">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Risk"
            description="Learners whose AI use costs more than they pay, and learners whose use jumped far above their own ordinary day."
        />

        <nav
            class="mb-4 inline-flex flex-wrap gap-2 rounded-xl border bg-card p-1"
            aria-label="Reporting range"
        >
            <Button
                v-for="range in ranges"
                :key="range.days"
                as-child
                :variant="range.days === activeDays ? 'default' : 'ghost'"
                size="sm"
            >
                <Link
                    :href="financeRisk.url({ query: { days: range.days } })"
                    preserve-scroll
                    :aria-current="
                        range.days === activeDays ? 'page' : undefined
                    "
                >
                    {{ range.label }}
                </Link>
            </Button>
        </nav>

        <div class="mb-4">
            <TrialAcquisitionCost
                :cents="props.trial_ai_cost_cents"
                :currency="props.currency"
            />
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Negative margin</CardTitle>
            </CardHeader>
            <CardContent class="px-0">
                <EmptyState
                    v-if="props.negative_margin.length === 0"
                    title="No learner is losing money"
                    description="Every paying learner in this range cost less in AI use than they paid."
                    :icon="ShieldAlertIcon"
                    class="px-4"
                />
                <div v-else class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Learner</TableHead>
                                <TableHead>Revenue</TableHead>
                                <TableHead>AI cost</TableHead>
                                <TableHead>Margin</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in props.negative_margin"
                                :key="row.user_id"
                            >
                                <TableCell class="font-medium">
                                    {{ row.name }}
                                    <span
                                        class="block text-xs break-all text-muted-foreground"
                                        >{{ row.email }}</span
                                    >
                                </TableCell>
                                <TableCell class="tabular-nums">{{
                                    money(row.revenue_cents)
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    money(row.ai_cost_cents)
                                }}</TableCell>
                                <TableCell
                                    class="text-destructive tabular-nums"
                                >
                                    {{ money(row.margin_cents) }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <Card class="mt-4">
            <CardHeader>
                <CardTitle>Usage spikes</CardTitle>
            </CardHeader>
            <CardContent class="px-0">
                <EmptyState
                    v-if="props.usage_spikes.length === 0"
                    title="No unusual use"
                    description="No learner used far more credits in the last day than on their own ordinary day."
                    :icon="ShieldAlertIcon"
                    class="px-4"
                />
                <div v-else class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Learner</TableHead>
                                <TableHead>Last 24 hours</TableHead>
                                <TableHead>Usually a day</TableHead>
                                <TableHead>Multiple</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in props.usage_spikes"
                                :key="row.user_id"
                            >
                                <TableCell class="font-medium">
                                    {{ row.name }}
                                    <span
                                        class="block text-xs break-all text-muted-foreground"
                                        >{{ row.email }}</span
                                    >
                                </TableCell>
                                <TableCell class="tabular-nums">{{
                                    formatCredits(row.credits_recent)
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    formatCredits(row.daily_average)
                                }}</TableCell>
                                <TableCell class="tabular-nums"
                                    >{{ row.multiple.toFixed(1) }}×</TableCell
                                >
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
