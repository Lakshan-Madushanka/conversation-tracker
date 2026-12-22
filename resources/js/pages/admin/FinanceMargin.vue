<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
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
import { margin as financeMargin } from '@/routes/admin/finance';
import type { FinanceMargin, FinancePlanMargin } from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<FinanceMargin>();

const ranges = [
    { days: 7, label: '7 days' },
    { days: 30, label: '30 days' },
    { days: 90, label: '90 days' },
    { days: 365, label: 'Year' },
] as const;

const activeDays = (() => {
    const from = new Date(`${props.range.from}T00:00:00`);
    const to = new Date(`${props.range.to}T00:00:00`);

    return Math.round((to.getTime() - from.getTime()) / 86_400_000) + 1;
})();

function money(cents: number): string {
    return formatCurrency(cents, props.currency);
}

function planTone(row: FinancePlanMargin): string {
    return row.net_cents < 0 ? 'text-destructive' : '';
}
</script>

<template>
    <div>
        <Head title="Margin">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Margin"
            description="What each plan, feature, model and provider earned after its AI cost."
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
                    :href="financeMargin.url({ query: { days: range.days } })"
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
                <CardTitle>By plan</CardTitle>
            </CardHeader>
            <CardContent class="px-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Plan</TableHead>
                                <TableHead>Income</TableHead>
                                <TableHead>AI cost</TableHead>
                                <TableHead>Net</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in props.by_plan"
                                :key="row.plan"
                            >
                                <TableCell class="font-medium">{{
                                    row.label
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    money(row.income_cents)
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    money(row.ai_cost_cents)
                                }}</TableCell>
                                <TableCell
                                    class="tabular-nums"
                                    :class="planTone(row)"
                                >
                                    {{ money(row.net_cents) }}
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="props.by_plan.length === 0">
                                <TableCell
                                    colspan="4"
                                    class="text-muted-foreground"
                                >
                                    No plan income in this range.
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>By feature</CardTitle>
                </CardHeader>
                <CardContent class="px-0">
                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Feature</TableHead>
                                    <TableHead>AI cost</TableHead>
                                    <TableHead>Platform charge</TableHead>
                                    <TableHead>Credits used</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow
                                    v-for="row in props.by_feature"
                                    :key="row.feature"
                                >
                                    <TableCell class="font-medium">{{
                                        row.label
                                    }}</TableCell>
                                    <TableCell class="tabular-nums">{{
                                        money(row.ai_cost_cents)
                                    }}</TableCell>
                                    <TableCell class="tabular-nums">{{
                                        money(row.platform_charge_cents)
                                    }}</TableCell>
                                    <TableCell class="tabular-nums">{{
                                        formatCredits(row.credits_used)
                                    }}</TableCell>
                                </TableRow>
                                <TableRow v-if="props.by_feature.length === 0">
                                    <TableCell
                                        colspan="4"
                                        class="text-muted-foreground"
                                    >
                                        No AI use in this range.
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>By model</CardTitle>
                </CardHeader>
                <CardContent class="px-0">
                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Model</TableHead>
                                    <TableHead>AI cost</TableHead>
                                    <TableHead>Platform charge</TableHead>
                                    <TableHead>Credits used</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow
                                    v-for="row in props.by_model"
                                    :key="`${row.provider}:${row.model}`"
                                >
                                    <TableCell class="font-medium">
                                        {{ row.label }}
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{ row.provider }}</span
                                        >
                                    </TableCell>
                                    <TableCell class="tabular-nums">{{
                                        money(row.ai_cost_cents)
                                    }}</TableCell>
                                    <TableCell class="tabular-nums">{{
                                        money(row.platform_charge_cents)
                                    }}</TableCell>
                                    <TableCell class="tabular-nums">{{
                                        formatCredits(row.credits_used)
                                    }}</TableCell>
                                </TableRow>
                                <TableRow v-if="props.by_model.length === 0">
                                    <TableCell
                                        colspan="4"
                                        class="text-muted-foreground"
                                    >
                                        No model use in this range.
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card class="mt-4">
            <CardHeader>
                <CardTitle>By provider</CardTitle>
            </CardHeader>
            <CardContent class="px-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Provider</TableHead>
                                <TableHead>AI cost</TableHead>
                                <TableHead>Platform charge</TableHead>
                                <TableHead>Credits used</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in props.by_provider"
                                :key="row.provider"
                            >
                                <TableCell class="font-medium">{{
                                    row.label
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    money(row.ai_cost_cents)
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    money(row.platform_charge_cents)
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    formatCredits(row.credits_used)
                                }}</TableCell>
                            </TableRow>
                            <TableRow v-if="props.by_provider.length === 0">
                                <TableCell
                                    colspan="4"
                                    class="text-muted-foreground"
                                >
                                    No provider use in this range.
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
