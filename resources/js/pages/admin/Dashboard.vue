<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    BanIcon,
    BanknoteIcon,
    ChartLineIcon,
    ChevronRightIcon,
    CircleAlertIcon,
    ClockAlertIcon,
    CpuIcon,
    CreditCardIcon,
    DatabaseBackupIcon,
    ScrollTextIcon,
    ShieldCheckIcon,
    SparklesIcon,
    TrendingUpIcon,
    TriangleAlertIcon,
    UserCheckIcon,
    UsersIcon,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatTile from '@/components/StatTile.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    attentionAlerts,
    attentionIsClear,
    outstandingCreditsHref,
    type AttentionAlertKey,
} from '@/lib/adminDashboard';
import {
    formatCredits,
    formatCurrency,
    relativeTime,
    shortDate,
} from '@/lib/format';
import { index as accountsIndex } from '@/routes/admin/accounts';
import { index as aiSettingsIndex } from '@/routes/admin/aiSettings';
import { index as auditLogIndex } from '@/routes/admin/auditLog';
import { index as financeIndex } from '@/routes/admin/finance';
import { index as plansIndex } from '@/routes/admin/plans';
import { index as subscribersIndex } from '@/routes/admin/subscribers';
import { backup as backupIndex } from '@/routes/settings';
import type { AdminDashboard } from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<AdminDashboard>();

const windowDates = computed(
    () => `${shortDate(props.window.from)} – ${shortDate(props.window.to)}`,
);

const alerts = computed(() => attentionAlerts(props.attention));
const allClear = computed(() => attentionIsClear(props.attention));
const creditsHref = outstandingCreditsHref();

const alertIcons: Record<AttentionAlertKey, Component> = {
    past_due: ClockAlertIcon,
    grace: BanIcon,
    net_negative: TriangleAlertIcon,
    negative_margin: CircleAlertIcon,
};

const shortcuts: {
    label: string;
    description: string;
    href: string;
    icon: Component;
}[] = [
    {
        label: 'Finance',
        description: 'Income, outcome, net profit and trends.',
        href: financeIndex.url(),
        icon: BanknoteIcon,
    },
    {
        label: 'Subscribers',
        description: 'Who is subscribed, on what plan, and what they net.',
        href: subscribersIndex.url(),
        icon: UserCheckIcon,
    },
    {
        label: 'Accounts',
        description: 'Identity and status of every account.',
        href: accountsIndex.url(),
        icon: UsersIcon,
    },
    {
        label: 'Plan management',
        description: 'Plans, prices and what each includes.',
        href: plansIndex.url(),
        icon: CreditCardIcon,
    },
    {
        label: 'AI settings',
        description: 'Models, rates and feature limits.',
        href: aiSettingsIndex.url(),
        icon: CpuIcon,
    },
    {
        label: 'Audit log',
        description: 'Every recorded admin and billing change.',
        href: auditLogIndex.url(),
        icon: ScrollTextIcon,
    },
    {
        label: 'Database backup',
        description: 'Download a copy of the entire database.',
        href: backupIndex.url(),
        icon: DatabaseBackupIcon,
    },
];

function money(cents: number): string {
    return formatCurrency(cents, props.currency);
}

function joinedLabel(createdAt: string | null): string {
    return createdAt === null
        ? 'Join date unknown'
        : `Joined ${shortDate(createdAt)}`;
}

function activityWhen(createdAt: string | null): string {
    return createdAt === null ? 'Time unknown' : relativeTime(createdAt);
}

function accountBadgeVariant(
    status: 'active' | 'suspended' | 'pending_deletion',
): 'destructive' | 'outline' {
    return status === 'suspended' ? 'destructive' : 'outline';
}

/** The net tile's one-line note, so an alarm never rests on colour alone. */
const netHint = computed(() =>
    props.finance.net_cents < 0
        ? 'Below zero — costs exceed income'
        : 'Income less outcome',
);
</script>

<template>
    <div>
        <Head title="Admin overview">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Overview"
            description="How the installation is doing, what needs attention, and what changed recently."
        />

        <section aria-labelledby="finance-pulse-heading">
            <div
                class="mb-2 flex flex-wrap items-baseline justify-between gap-2"
            >
                <h2 id="finance-pulse-heading" class="text-lg font-semibold">
                    Finance pulse
                </h2>
                <Link
                    :href="financeIndex.url()"
                    class="rounded-sm text-sm font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-3 focus-visible:ring-ring/50"
                >
                    Open Finance
                </Link>
            </div>

            <p class="mb-3 text-sm text-muted-foreground">
                {{ props.window.label }} · {{ windowDates }}
            </p>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <StatTile
                    label="MRR"
                    :value="money(props.finance.mrr_cents)"
                    :icon="BanknoteIcon"
                    hint="Recurring monthly revenue"
                />
                <StatTile
                    label="Active subscribers"
                    :value="props.finance.active_subscribers"
                    :icon="UsersIcon"
                    hint="Paying subscribers right now"
                />
                <StatTile
                    label="Trials running"
                    :value="props.finance.on_trial"
                    :icon="SparklesIcon"
                    hint="Free trials in progress"
                />
                <StatTile
                    label="Income · last 30 days"
                    :value="money(props.finance.income_cents)"
                    :icon="TrendingUpIcon"
                    hint="From the nightly statement"
                />
                <StatTile
                    label="Net profit · last 30 days"
                    :value="money(props.finance.net_cents)"
                    :icon="ChartLineIcon"
                    :tone="
                        props.finance.net_cents < 0 ? 'destructive' : 'default'
                    "
                    :hint="netHint"
                />
            </div>
        </section>

        <Card class="mt-6">
            <CardHeader>
                <CardTitle as="h2">Needs attention</CardTitle>
            </CardHeader>
            <CardContent>
                <div
                    v-if="allClear"
                    class="flex items-start gap-3 rounded-lg border border-dashed p-4"
                >
                    <ShieldCheckIcon
                        class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium">Nothing needs attention</p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            No past-due or grace subscribers, no net-negative
                            subscribers and no negative-margin accounts in the
                            last 30 days.
                        </p>
                    </div>
                </div>

                <ul v-else class="divide-y">
                    <li v-for="alert in alerts" :key="alert.key">
                        <Link
                            :href="alert.href"
                            class="flex items-center justify-between gap-3 rounded-lg px-1 py-3 text-sm font-medium transition-colors outline-none hover:bg-accent/50 focus-visible:ring-3 focus-visible:ring-ring/50"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                <component
                                    :is="alertIcons[alert.key]"
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span class="min-w-0 break-words">{{
                                    alert.label
                                }}</span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                <Badge
                                    variant="destructive"
                                    class="tabular-nums"
                                >
                                    {{ alert.count }}
                                </Badge>
                                <ChevronRightIcon
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </span>
                        </Link>
                    </li>
                </ul>

                <div class="border-t pt-2" :class="allClear ? 'mt-4' : 'mt-3'">
                    <Link
                        :href="creditsHref"
                        class="flex items-center justify-between gap-3 rounded-lg px-1 py-2.5 text-sm transition-colors outline-none hover:bg-accent/50 focus-visible:ring-3 focus-visible:ring-ring/50"
                    >
                        <span class="min-w-0">
                            <span class="block font-medium"
                                >Outstanding credits</span
                            >
                            <span class="block text-xs text-muted-foreground">
                                Live balance across all accounts
                            </span>
                        </span>
                        <span
                            class="flex shrink-0 items-center gap-2 tabular-nums"
                        >
                            <span class="font-medium">
                                {{
                                    formatCredits(
                                        props.attention.outstanding_credits,
                                    )
                                }}
                            </span>
                            <span class="text-xs text-muted-foreground"
                                >credits</span
                            >
                            <ChevronRightIcon
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </span>
                    </Link>
                </div>
            </CardContent>
        </Card>

        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between gap-2"
                >
                    <CardTitle as="h2">Recent activity</CardTitle>
                    <Link
                        :href="auditLogIndex.url()"
                        class="rounded-sm text-sm font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-3 focus-visible:ring-ring/50"
                    >
                        Audit log
                    </Link>
                </CardHeader>
                <CardContent class="px-0">
                    <EmptyState
                        v-if="props.activity.length === 0"
                        title="No changes recorded yet"
                        description="Account, plan and billing changes appear here when they happen after a new installation."
                        :icon="ScrollTextIcon"
                        class="mx-4"
                    />

                    <ul v-else class="divide-y">
                        <li
                            v-for="item in props.activity"
                            :key="item.id"
                            class="px-4 py-2.5 first:pt-0 last:pb-0"
                        >
                            <p class="text-sm font-medium break-words">
                                {{ item.label }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ item.actor }} ·
                                <time
                                    v-if="item.created_at"
                                    :datetime="item.created_at"
                                    :title="item.created_at"
                                    >{{ activityWhen(item.created_at) }}</time
                                >
                                <span v-else>{{ activityWhen(null) }}</span>
                            </p>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between gap-2"
                >
                    <CardTitle as="h2">Newest accounts</CardTitle>
                    <Link
                        :href="accountsIndex.url()"
                        class="rounded-sm text-sm font-medium text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-3 focus-visible:ring-ring/50"
                    >
                        Accounts
                    </Link>
                </CardHeader>
                <CardContent class="px-0">
                    <EmptyState
                        v-if="props.newest_accounts.length === 0"
                        title="No accounts yet"
                        description="New accounts appear here as people join."
                        :icon="UsersIcon"
                        class="mx-4"
                    />

                    <ul v-else class="divide-y">
                        <li
                            v-for="account in props.newest_accounts"
                            :key="account.id"
                            class="flex items-start justify-between gap-3 px-4 py-2.5 first:pt-0 last:pb-0"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium">
                                    {{ account.name }}
                                </p>
                                <p
                                    class="truncate text-xs break-all text-muted-foreground"
                                >
                                    {{ account.email }}
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ joinedLabel(account.created_at) }}
                                </p>
                            </div>
                            <Badge
                                v-if="account.status !== 'active'"
                                :variant="accountBadgeVariant(account.status)"
                            >
                                {{ account.status_label }}
                            </Badge>
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </div>

        <section class="mt-6" aria-labelledby="shortcuts-heading">
            <h2 id="shortcuts-heading" class="mb-2 text-lg font-semibold">
                Shortcuts
            </h2>
            <div
                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <Link
                    v-for="shortcut in shortcuts"
                    :key="shortcut.href"
                    :href="shortcut.href"
                    class="flex items-start gap-3 rounded-xl border bg-card p-4 transition-colors outline-none hover:bg-accent/50 focus-visible:ring-3 focus-visible:ring-ring/50"
                >
                    <component
                        :is="shortcut.icon"
                        class="mt-0.5 size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="min-w-0">
                        <span class="block text-sm font-medium">{{
                            shortcut.label
                        }}</span>
                        <span
                            class="mt-0.5 block text-xs text-muted-foreground"
                            >{{ shortcut.description }}</span
                        >
                    </span>
                </Link>
            </div>
        </section>
    </div>
</template>
