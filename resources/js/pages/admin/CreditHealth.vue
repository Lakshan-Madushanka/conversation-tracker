<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CoinsIcon } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import TrialAcquisitionCost from '@/components/finance/TrialAcquisitionCost.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatCredits, formatCurrency, formatPercent } from '@/lib/format';
import { creditHealth as financeCreditHealth } from '@/routes/admin/finance';
import { adjust as adjustCredits } from '@/routes/admin/finance/creditHealth';
import type { CreditHealth } from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<
    CreditHealth & {
        status?: string | null;
    }
>();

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

const form = useForm<{
    email: string;
    credits: string;
    reason: string;
}>({
    email: '',
    credits: '',
    reason: '',
});

function submit(): void {
    form.post(adjustCredits.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <div>
        <Head title="Credit health">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Credit health"
            description="Granted, drawn and expired credits, the balance still held, and the top-up revenue beside it."
        />

        <p
            v-if="props.status"
            role="status"
            class="mb-4 rounded-lg bg-muted px-3 py-2 text-sm"
        >
            {{ props.status }}
        </p>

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
                    :href="
                        financeCreditHealth.url({ query: { days: range.days } })
                    "
                    preserve-scroll
                    :aria-current="
                        range.days === activeDays ? 'page' : undefined
                    "
                >
                    {{ range.label }}
                </Link>
            </Button>
        </nav>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <TrialAcquisitionCost
                :cents="props.trial_ai_cost_cents"
                :currency="props.currency"
            />
            <Card>
                <CardHeader><CardTitle>Granted</CardTitle></CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatCredits(props.summary.granted) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        credits granted in this range
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>Used</CardTitle></CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatCredits(props.summary.used) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        credits drawn by AI use
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    ><CardTitle>Expired (breakage)</CardTitle></CardHeader
                >
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatCredits(props.summary.expired) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ formatPercent(props.summary.breakage_rate) }} of
                        granted credits expired unused
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>Outstanding</CardTitle></CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatCredits(props.summary.outstanding) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        still spendable across every account right now
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>Top-up revenue</CardTitle></CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{
                            formatCurrency(
                                props.summary.topup_revenue_cents,
                                props.currency,
                            )
                        }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ props.summary.topups_sold }} top-ups sold
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card class="mt-4">
            <CardHeader>
                <CardTitle>Adjust a learner's credits</CardTitle>
            </CardHeader>
            <CardContent>
                <p class="mb-3 text-sm text-muted-foreground">
                    A positive number adds credits, a negative number takes them
                    away. The reason is stored on the audit row and is
                    mandatory.
                </p>

                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="adjust-email">Learner email</Label>
                            <Input
                                id="adjust-email"
                                v-model="form.email"
                                type="email"
                                autocomplete="off"
                                :aria-invalid="Boolean(form.errors.email)"
                                :aria-describedby="
                                    form.errors.email
                                        ? 'adjust-email-error'
                                        : undefined
                                "
                            />
                            <p
                                v-if="form.errors.email"
                                id="adjust-email-error"
                                role="alert"
                                class="text-sm text-destructive"
                            >
                                {{ form.errors.email }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="adjust-credits">Credits</Label>
                            <Input
                                id="adjust-credits"
                                v-model="form.credits"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="e.g. 50 or -25"
                                :aria-invalid="Boolean(form.errors.credits)"
                                :aria-describedby="
                                    form.errors.credits
                                        ? 'adjust-credits-error'
                                        : undefined
                                "
                            />
                            <p
                                v-if="form.errors.credits"
                                id="adjust-credits-error"
                                role="alert"
                                class="text-sm text-destructive"
                            >
                                {{ form.errors.credits }}
                            </p>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="adjust-reason">Reason</Label>
                        <Textarea
                            id="adjust-reason"
                            v-model="form.reason"
                            rows="2"
                            :aria-invalid="Boolean(form.errors.reason)"
                            :aria-describedby="
                                form.errors.reason
                                    ? 'adjust-reason-error'
                                    : undefined
                            "
                        />
                        <p
                            v-if="form.errors.reason"
                            id="adjust-reason-error"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ form.errors.reason }}
                        </p>
                    </div>

                    <Button type="submit" :disabled="form.processing">
                        <CoinsIcon aria-hidden="true" />
                        Record adjustment
                    </Button>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
