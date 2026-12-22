<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { CoinsIcon, ReceiptTextIcon, SparklesIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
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
    formatCredits,
    formatCurrency,
    shortDate,
    shortDateTime,
} from '@/lib/format';
import { index as plansIndex } from '@/routes/plans';
import type { BillingHistory } from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<BillingHistory>();

const planLabel = computed(() => {
    if (props.subscription.subscribed) {
        return props.subscription.plan ?? 'Premium';
    }

    if (props.subscription.on_trial) {
        return 'Free trial';
    }

    return 'Free';
});

const statusLine = computed(() => {
    if (props.subscription.subscribed) {
        if (props.subscription.scheduled_plan !== null) {
            return `Changes to ${props.subscription.scheduled_plan} at the next renewal.`;
        }

        if (props.subscription.on_grace_period) {
            return props.subscription.ends_at === null
                ? 'Your subscription is ending.'
                : `Access continues until ${shortDate(props.subscription.ends_at)}.`;
        }

        return 'Your subscription renews automatically.';
    }

    if (props.subscription.on_trial) {
        return props.subscription.trial_ends_at === null
            ? 'Your trial is running.'
            : `Your trial ends ${shortDate(props.subscription.trial_ends_at)}.`;
    }

    return 'Choose a plan to unlock Review, Progress and AI Mode.';
});

function money(cents: number): string {
    return formatCurrency(cents, props.currency);
}
</script>

<template>
    <div class="space-y-6">
        <Head title="Billing" />

        <PageHeader
            title="Billing"
            description="Your plan, your credit balance, and what your credits were spent on."
        >
            <template #actions>
                <Button as-child>
                    <Link :href="plansIndex.url()">
                        <SparklesIcon aria-hidden="true" />
                        Plans
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>Credit balance</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-3xl font-semibold tabular-nums">
                        {{ formatCredits(props.balance) }}
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        credits left to spend on AI use
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Plan</CardTitle>
                </CardHeader>
                <CardContent>
                    <div class="flex items-center gap-2">
                        <p class="text-xl font-semibold">{{ planLabel }}</p>
                        <Badge
                            v-if="props.subscription.on_trial"
                            variant="secondary"
                            >Trial</Badge
                        >
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ statusLine }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Credit grants</CardTitle>
            </CardHeader>
            <CardContent class="px-0">
                <EmptyState
                    v-if="props.grants.length === 0"
                    title="No credits yet"
                    description="Trial, plan and top-up credits appear here when they are granted."
                    :icon="CoinsIcon"
                    class="px-4"
                />
                <div v-else class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Granted</TableHead>
                                <TableHead>Type</TableHead>
                                <TableHead>Credits</TableHead>
                                <TableHead>Left</TableHead>
                                <TableHead>Expires</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="grant in props.grants"
                                :key="grant.id"
                            >
                                <TableCell class="whitespace-nowrap">
                                    {{
                                        grant.created_at === null
                                            ? '—'
                                            : shortDate(grant.created_at)
                                    }}
                                </TableCell>
                                <TableCell>{{ grant.type_label }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    formatCredits(grant.credits)
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    formatCredits(grant.remaining)
                                }}</TableCell>
                                <TableCell class="whitespace-nowrap">{{
                                    shortDate(grant.expires_at)
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Where your credits went</CardTitle>
            </CardHeader>
            <CardContent class="px-0">
                <EmptyState
                    v-if="props.usage.length === 0"
                    title="No AI use yet"
                    description="Each feature you use draws from your credit balance and is listed here."
                    :icon="ReceiptTextIcon"
                    class="px-4"
                />
                <div v-else class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Feature</TableHead>
                                <TableHead>Credits used</TableHead>
                                <TableHead>When</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="row in props.usage" :key="row.id">
                                <TableCell class="font-medium">{{
                                    row.label
                                }}</TableCell>
                                <TableCell class="tabular-nums">{{
                                    formatCredits(row.credits)
                                }}</TableCell>
                                <TableCell class="whitespace-nowrap">
                                    {{
                                        row.created_at === null
                                            ? '�?"'
                                            : shortDateTime(row.created_at)
                                    }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Payments and refunds</CardTitle>
            </CardHeader>
            <CardContent class="px-0">
                <EmptyState
                    v-if="props.payments.length === 0"
                    title="No payments yet"
                    description="Your subscription and top-up history will appear here."
                    :icon="ReceiptTextIcon"
                    class="px-4"
                />
                <div v-else class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>When</TableHead>
                                <TableHead>What</TableHead>
                                <TableHead>Amount</TableHead>
                                <TableHead>Reference</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="payment in props.payments"
                                :key="payment.id"
                            >
                                <TableCell class="whitespace-nowrap">
                                    {{ shortDate(payment.occurred_at) }}
                                </TableCell>
                                <TableCell>
                                    <span class="font-medium">{{
                                        payment.type_label
                                    }}</span>
                                    <span
                                        v-if="payment.plan"
                                        class="block text-xs text-muted-foreground"
                                        >{{ payment.plan }}</span
                                    >
                                </TableCell>
                                <TableCell class="tabular-nums">
                                    {{ money(payment.amount_cents) }}
                                </TableCell>
                                <TableCell
                                    class="max-w-40 truncate text-xs text-muted-foreground"
                                    :title="payment.reference ?? undefined"
                                >
                                    {{ payment.reference ?? '—' }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <Card v-if="!props.subscription.subscribed">
            <CardHeader>
                <CardTitle>Need more credits?</CardTitle>
            </CardHeader>
            <CardContent>
                <p class="text-sm text-muted-foreground">
                    A top-up adds
                    {{ formatCredits(props.topup.credits) }} credits for
                    {{ money(props.topup.price_cents) }} and is offered once
                    your plan's allowance is spent.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
