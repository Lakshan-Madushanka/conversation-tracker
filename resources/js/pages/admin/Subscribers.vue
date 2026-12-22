<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowUpDownIcon,
    DownloadIcon,
    SearchIcon,
    UsersIcon,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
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
    formatDollarCurrency,
    shortDate,
} from '@/lib/format';
import { jsonRequest } from '@/lib/http';
import {
    exportMethod,
    index as subscribersIndex,
    show as subscribersShow,
} from '@/routes/admin/subscribers';
import type {
    AdminSubscriberFilters,
    AdminSubscriberRow,
    AdminSubscribersSummary,
    SubscriberDetail,
    SubscriberFilterOption,
} from '@/types';
import type { LaravelPaginator } from '@/types/types';

defineOptions({ layout: AppLayout });

/**
 * The subscribers directory: who is subscribed, on what plan, for how long,
 * and what they net the product.
 *
 * Every figure is the server's — derived from local billing data only. This
 * page shows identity and billing and never a learner's sessions, notebooks,
 * reviews or progress, and its read-only exports carry the same boundary.
 */

const props = defineProps<{
    subscribers: LaravelPaginator<AdminSubscriberRow>;
    filters: AdminSubscriberFilters;
    summary: AdminSubscribersSummary;
    status_options: SubscriberFilterOption[];
    period_options: SubscriberFilterOption[];
    duration_options: SubscriberFilterOption[];
    sort_options: SubscriberFilterOption[];
}>();

const search = ref<string>(props.filters.q);
const status = ref<string>(props.filters.status);
const plan = ref<string>(props.filters.plan ?? '');
const period = ref<string>(props.filters.period);
const from = ref<string>(props.filters.from ?? '');
const to = ref<string>(props.filters.to ?? '');
const duration = ref<string>(props.filters.duration);
const hasIncome = ref<boolean>(props.filters.has_income);
const netNegative = ref<boolean>(props.filters.net_negative);
const hasRefund = ref<boolean>(props.filters.has_refund);
const sort = ref<string>(props.filters.sort);

const planChoices = computed<SubscriberFilterOption[]>(() => [
    { value: '', label: 'All plans' },
    ...props.summary.plans.map(({ slug, name }) => ({
        value: slug,
        label: name,
    })),
    { value: 'none', label: 'Trial / unknown only' },
]);

const narrowed = computed(
    () =>
        props.filters.q !== '' ||
        props.filters.status !== 'current' ||
        props.filters.plan !== null ||
        props.filters.period !== 'all' ||
        props.filters.from !== null ||
        props.filters.to !== null ||
        props.filters.duration !== 'any' ||
        props.filters.has_income ||
        props.filters.net_negative ||
        props.filters.has_refund ||
        props.filters.sort !== 'newest',
);

function sortBy(
    high: AdminSubscriberFilters['sort'],
    low: AdminSubscriberFilters['sort'],
): void {
    sort.value = sort.value === high ? low : high;
    visit();
}

const countLabel = computed(() => {
    if (props.subscribers.total === 0) {
        return narrowed.value
            ? 'No subscribers match these filters'
            : 'No subscribers yet';
    }

    const first = props.subscribers.from ?? 0;
    const last = props.subscribers.to ?? 0;

    return `Showing ${first}–${last} of ${props.subscribers.total} subscribers`;
});

/** The filters as they belong in the address; defaults are left out. */
function directoryQuery(): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    const chosenSearch = search.value.trim();

    if (chosenSearch !== '') {
        query.q = chosenSearch;
    }

    if (status.value !== 'current') {
        query.status = status.value;
    }

    if (plan.value !== '') {
        query.plan = plan.value;
    }

    if (period.value !== 'all') {
        query.period = period.value;
    }

    if (from.value !== '') {
        query.from = from.value;
    }

    if (to.value !== '') {
        query.to = to.value;
    }

    if (duration.value !== 'any') {
        query.duration = duration.value;
    }

    if (hasIncome.value) {
        query.has_income = '1';
    }

    if (netNegative.value) {
        query.net_negative = '1';
    }

    if (hasRefund.value) {
        query.has_refund = '1';
    }

    if (sort.value !== 'newest') {
        query.sort = sort.value;
    }

    return query;
}

/**
 * Read the directory again with the chosen filters, keeping the page so the
 * search box never loses focus mid-visit.
 */
function visit(page: number = 1): void {
    const query = directoryQuery();

    if (page > 1) {
        query.page = page;
    }

    router.get(
        subscribersIndex.url({ query }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function clearFilters(): void {
    search.value = '';
    status.value = 'current';
    plan.value = '';
    period.value = 'all';
    from.value = '';
    to.value = '';
    duration.value = 'any';
    hasIncome.value = false;
    netNegative.value = false;
    hasRefund.value = false;
    sort.value = 'newest';

    visit();
}

const selected = ref<AdminSubscriberRow | null>(null);
const detailOpen = ref(false);
const detail = ref<SubscriberDetail | null>(null);
const detailLoading = ref(false);
const detailFailed = ref(false);

async function openDetail(row: AdminSubscriberRow): Promise<void> {
    selected.value = row;
    detail.value = null;
    detailFailed.value = false;
    detailOpen.value = true;
    detailLoading.value = true;

    try {
        const response = await jsonRequest(
            subscribersShow.url({ account: row.id }),
        );

        if (!response.ok) {
            throw new Error(`Detail request failed with ${response.status}`);
        }

        const payload = (await response.json()) as { data: SubscriberDetail };

        detail.value = payload.data;
    } catch {
        detailFailed.value = true;
    } finally {
        detailLoading.value = false;
    }
}

function statusVariant(
    subscriberStatus: AdminSubscriberRow['status'],
): 'secondary' | 'destructive' | 'outline' {
    if (subscriberStatus === 'past_due') {
        return 'destructive';
    }

    if (subscriberStatus === 'active') {
        return 'secondary';
    }

    return 'outline';
}

function money(cents: number): string {
    return formatCurrency(cents);
}

function dateLabel(iso: string | null): string {
    return iso === null ? '—' : shortDate(iso);
}

/** What the "ends/renews" column says for the row's situation. */
function endsLabel(row: AdminSubscriberRow): string {
    if (row.status === 'trial') {
        return `Trial ends ${dateLabel(row.trial_ends_at)}`;
    }

    if (row.status === 'grace') {
        return `Access until ${dateLabel(row.ends_at)}`;
    }

    if (row.status === 'ended') {
        return row.ends_at === null
            ? 'No end date'
            : `Ended ${dateLabel(row.ends_at)}`;
    }

    return row.period_end_at === null
        ? '—'
        : `Renews ${dateLabel(row.period_end_at)}`;
}
</script>

<template>
    <div>
        <Head title="Subscribers">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Subscribers"
            description="Who is subscribed, on what plan, and what they net the product. Billing and identity only."
        >
            <template #actions>
                <Button as-child variant="outline">
                    <a :href="exportMethod.url({ query: directoryQuery() })">
                        <DownloadIcon aria-hidden="true" />
                        Export CSV
                    </a>
                </Button>
            </template>
        </PageHeader>

        <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <Card>
                <CardHeader>
                    <CardTitle>Current subscribers</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ summary.current }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ summary.on_trial }} of them on trial
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Monthly recurring</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ money(summary.mrr_cents) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Active and trialing subscriptions
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Net income</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ money(summary.period_net_cents) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{
                            summary.period_income_cents === 0
                                ? 'All time'
                                : `${money(summary.period_income_cents)} gross in the shown window`
                        }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Outcome</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatDollarCurrency(summary.period_outcome_cost) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        AI cost in the shown window
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Needs attention</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ summary.net_negative }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Net-negative in the window · {{ summary.ended }} ended
                    </p>
                </CardContent>
            </Card>
        </div>

        <form
            class="mb-4 rounded-xl border bg-card p-4"
            role="search"
            @submit.prevent="visit()"
        >
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="sm:col-span-2">
                    <Label for="subscriber-search">Search subscribers</Label>
                    <div class="mt-1.5 flex gap-2">
                        <Input
                            id="subscriber-search"
                            v-model="search"
                            type="search"
                            autocomplete="off"
                            placeholder="Name or email"
                        />
                        <Button type="submit">
                            <SearchIcon aria-hidden="true" />
                            Search
                        </Button>
                    </div>
                </div>

                <div>
                    <Label for="subscriber-status">Status</Label>
                    <NativeSelect
                        id="subscriber-status"
                        class="mt-1.5 w-full"
                        v-model="status"
                        @update:model-value="visit()"
                    >
                        <NativeSelectOption
                            v-for="choice in status_options"
                            :key="choice.value"
                            :value="choice.value"
                        >
                            {{ choice.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div>
                    <Label for="subscriber-plan">Plan</Label>
                    <NativeSelect
                        id="subscriber-plan"
                        class="mt-1.5 w-full"
                        v-model="plan"
                        @update:model-value="visit()"
                    >
                        <NativeSelectOption
                            v-for="choice in planChoices"
                            :key="choice.value"
                            :value="choice.value"
                        >
                            {{ choice.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div>
                    <Label for="subscriber-period">Subscribed</Label>
                    <NativeSelect
                        id="subscriber-period"
                        class="mt-1.5 w-full"
                        v-model="period"
                        @update:model-value="visit()"
                    >
                        <NativeSelectOption
                            v-for="choice in period_options"
                            :key="choice.value"
                            :value="choice.value"
                        >
                            {{ choice.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div>
                    <Label for="subscriber-duration">Member for</Label>
                    <NativeSelect
                        id="subscriber-duration"
                        class="mt-1.5 w-full"
                        v-model="duration"
                        @update:model-value="visit()"
                    >
                        <NativeSelectOption
                            v-for="choice in duration_options"
                            :key="choice.value"
                            :value="choice.value"
                        >
                            {{ choice.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div>
                    <Label for="subscriber-from">From date</Label>
                    <Input
                        id="subscriber-from"
                        v-model="from"
                        type="date"
                        class="mt-1.5"
                    />
                </div>

                <div>
                    <Label for="subscriber-to">To date</Label>
                    <Input
                        id="subscriber-to"
                        v-model="to"
                        type="date"
                        class="mt-1.5"
                    />
                </div>

                <div>
                    <Label for="subscriber-sort">Sort by</Label>
                    <NativeSelect
                        id="subscriber-sort"
                        class="mt-1.5 w-full"
                        v-model="sort"
                        @update:model-value="visit()"
                    >
                        <NativeSelectOption
                            v-for="choice in sort_options"
                            :key="choice.value"
                            :value="choice.value"
                        >
                            {{ choice.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <fieldset class="sm:col-span-2 lg:col-span-4">
                    <legend class="mb-1.5 text-sm font-medium">Triage</legend>
                    <div class="flex flex-wrap gap-x-6 gap-y-2">
                        <label
                            class="flex items-center gap-2 text-sm"
                            for="subscriber-has-income"
                        >
                            <Checkbox
                                id="subscriber-has-income"
                                v-model="hasIncome"
                                @update:model-value="visit()"
                            />
                            Paid in the window
                        </label>
                        <label
                            class="flex items-center gap-2 text-sm"
                            for="subscriber-net-negative"
                        >
                            <Checkbox
                                id="subscriber-net-negative"
                                v-model="netNegative"
                                @update:model-value="visit()"
                            />
                            Net-negative
                        </label>
                        <label
                            class="flex items-center gap-2 text-sm"
                            for="subscriber-has-refund"
                        >
                            <Checkbox
                                id="subscriber-has-refund"
                                v-model="hasRefund"
                                @update:model-value="visit()"
                            />
                            Refunded or disputed
                        </label>
                        <Button
                            v-if="from || to"
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="
                                from = '';
                                to = '';
                                visit();
                            "
                        >
                            Clear dates
                        </Button>
                    </div>
                </fieldset>
            </div>

            <div v-if="narrowed" class="mt-3">
                <Button type="button" variant="ghost" @click="clearFilters">
                    Clear search and filters
                </Button>
            </div>
        </form>

        <p
            class="mb-3 text-sm text-muted-foreground"
            role="status"
            aria-live="polite"
        >
            {{ countLabel }}
        </p>

        <EmptyState
            v-if="subscribers.data.length === 0"
            :title="narrowed ? 'No matching subscribers' : 'No subscribers yet'"
            :description="
                narrowed
                    ? 'Try a different name, email, status, plan or date range.'
                    : 'Subscribers appear here as people start trials and plans.'
            "
            :icon="UsersIcon"
        />

        <template v-else>
            <!-- Narrow screens: one card per subscriber, so nothing scrolls sideways. -->
            <ul class="grid gap-3 md:hidden" aria-label="Subscribers">
                <li
                    v-for="row in subscribers.data"
                    :key="row.id"
                    class="rounded-xl border bg-card p-4"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ row.name }}</p>
                            <p
                                class="truncate text-sm break-all text-muted-foreground"
                            >
                                {{ row.email }}
                            </p>
                        </div>
                        <Badge :variant="statusVariant(row.status)">
                            {{ row.status_label }}
                        </Badge>
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Plan</dt>
                            <dd>
                                {{ row.plan_name ?? '—' }}
                                <span
                                    v-if="row.scheduled_plan_name"
                                    class="text-muted-foreground"
                                >
                                    → {{ row.scheduled_plan_name }}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Subscribed</dt>
                            <dd>
                                {{ dateLabel(row.subscribed_at) }}
                                <span
                                    v-if="row.duration_label"
                                    class="text-muted-foreground"
                                >
                                    ({{ row.duration_label }})
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Net income</dt>
                            <dd class="tabular-nums">
                                {{ money(row.net_cents) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Outcome</dt>
                            <dd class="tabular-nums">
                                {{ formatDollarCurrency(row.outcome_cost) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Access</dt>
                            <dd>{{ endsLabel(row) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="w-full"
                            @click="openDetail(row)"
                        >
                            View billing
                        </Button>
                    </div>
                </li>
            </ul>

            <!-- Wider screens: the same rows as a table. -->
            <div class="hidden rounded-xl border bg-card md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Account</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Plan</TableHead>
                            <TableHead>Subscribed</TableHead>
                            <TableHead class="text-right">Net income</TableHead>
                            <TableHead class="text-right">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="-me-3"
                                    @click="
                                        sortBy('outcome_high', 'outcome_low')
                                    "
                                >
                                    Outcome
                                    <ArrowUpDownIcon aria-hidden="true" />
                                </Button>
                            </TableHead>
                            <TableHead>Last paid</TableHead>
                            <TableHead>Access</TableHead>
                            <TableHead class="text-right">Actions</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in subscribers.data" :key="row.id">
                            <TableCell>
                                <p class="font-medium">{{ row.name }}</p>
                                <p class="text-sm text-muted-foreground">
                                    {{ row.email }}
                                </p>
                            </TableCell>
                            <TableCell>
                                <Badge :variant="statusVariant(row.status)">
                                    {{ row.status_label }}
                                </Badge>
                            </TableCell>
                            <TableCell>
                                {{ row.plan_name ?? '—' }}
                                <p
                                    v-if="row.scheduled_plan_name"
                                    class="text-xs text-muted-foreground"
                                >
                                    → {{ row.scheduled_plan_name }}
                                </p>
                            </TableCell>
                            <TableCell>
                                {{ dateLabel(row.subscribed_at) }}
                                <p
                                    v-if="row.duration_label"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ row.duration_label }}
                                </p>
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ money(row.net_cents) }}
                            </TableCell>
                            <TableCell class="text-right tabular-nums">
                                {{ formatDollarCurrency(row.outcome_cost) }}
                            </TableCell>
                            <TableCell>
                                {{ dateLabel(row.last_paid_at) }}
                                <p
                                    v-if="row.last_paid_cents !== null"
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ money(row.last_paid_cents) }}
                                </p>
                            </TableCell>
                            <TableCell>{{ endsLabel(row) }}</TableCell>
                            <TableCell class="text-right">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="openDetail(row)"
                                >
                                    View
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <nav
                v-if="subscribers.last_page > 1"
                class="mt-6 flex items-center justify-between gap-3"
                aria-label="Subscriber pages"
            >
                <Button
                    v-if="subscribers.prev_page_url"
                    as-child
                    variant="outline"
                >
                    <Link :href="subscribers.prev_page_url" preserve-scroll>
                        Previous
                    </Link>
                </Button>
                <Button v-else variant="outline" disabled>Previous</Button>

                <p class="text-sm text-muted-foreground">
                    Page {{ subscribers.current_page }} of
                    {{ subscribers.last_page }}
                </p>

                <Button
                    v-if="subscribers.next_page_url"
                    as-child
                    variant="outline"
                >
                    <Link :href="subscribers.next_page_url" preserve-scroll>
                        Next
                    </Link>
                </Button>
                <Button v-else variant="outline" disabled>Next</Button>
            </nav>
        </template>

        <Dialog v-model:open="detailOpen">
            <DialogContent
                v-if="selected"
                class="max-h-[calc(100vh-2rem)] overflow-y-auto sm:max-w-2xl"
            >
                <DialogHeader>
                    <DialogTitle>Subscriber billing</DialogTitle>
                    <DialogDescription>
                        {{ selected.name }} ({{ selected.email }})
                    </DialogDescription>
                </DialogHeader>

                <div v-if="detailLoading" class="space-y-3" aria-busy="true">
                    <p class="text-sm text-muted-foreground">Loading…</p>
                    <div class="h-24 animate-pulse rounded-lg bg-muted" />
                </div>

                <p
                    v-else-if="detailFailed"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    The billing record could not be loaded. Try again.
                </p>

                <div v-else-if="detail" class="space-y-5 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <Badge :variant="statusVariant(detail.status)">
                            {{ detail.status_label }}
                        </Badge>
                        <span v-if="detail.plan" class="font-medium">
                            {{ detail.plan.name }}
                        </span>
                        <span
                            v-if="detail.scheduled_plan"
                            class="text-muted-foreground"
                        >
                            → {{ detail.scheduled_plan.name }} scheduled
                        </span>
                        <span class="text-muted-foreground">
                            · credits {{ formatCredits(detail.credit_balance) }}
                        </span>
                    </div>

                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2">
                        <div>
                            <dt class="text-muted-foreground">
                                Account created
                            </dt>
                            <dd>{{ dateLabel(detail.created_at) }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Trial</dt>
                            <dd>
                                <template v-if="detail.trial.running">
                                    Running until
                                    {{ dateLabel(detail.trial.ends_at) }}
                                </template>
                                <template v-else-if="detail.trial.used_at">
                                    Used {{ dateLabel(detail.trial.used_at) }}
                                </template>
                                <template v-else>Never started</template>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Gross paid</dt>
                            <dd class="tabular-nums">
                                {{ money(detail.lifetime.gross_cents) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                Net (lifetime)
                            </dt>
                            <dd class="tabular-nums">
                                {{ money(detail.lifetime.net_cents) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                Refunds / disputes
                            </dt>
                            <dd class="tabular-nums">
                                {{ money(detail.lifetime.refund_cents) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Stripe fees</dt>
                            <dd class="tabular-nums">
                                {{ money(detail.lifetime.fee_cents) }}
                            </dd>
                        </div>
                    </dl>

                    <section aria-label="Money history">
                        <h3 class="mb-2 font-medium">Money history</h3>
                        <p
                            v-if="detail.transactions.length === 0"
                            class="text-muted-foreground"
                        >
                            No money has moved on this account.
                        </p>
                        <ul v-else class="space-y-1.5">
                            <li
                                v-for="transaction in detail.transactions"
                                :key="transaction.id"
                                class="flex items-baseline justify-between gap-3"
                            >
                                <span class="min-w-0">
                                    {{ transaction.type_label }}
                                    <span class="text-muted-foreground">
                                        ·
                                        {{ shortDate(transaction.occurred_at) }}
                                        <template v-if="transaction.stripe_ref">
                                            ·
                                            {{
                                                transaction.stripe_ref
                                            }}</template
                                        >
                                    </span>
                                </span>
                                <span
                                    class="shrink-0 tabular-nums"
                                    :class="
                                        transaction.direction === 'income'
                                            ? ''
                                            : 'text-destructive'
                                    "
                                >
                                    {{
                                        transaction.direction === 'income'
                                            ? '+'
                                            : '−'
                                    }}{{ money(transaction.amount_cents) }}
                                </span>
                            </li>
                        </ul>
                    </section>

                    <section aria-label="Subscriptions">
                        <h3 class="mb-2 font-medium">Subscriptions</h3>
                        <p
                            v-if="detail.subscriptions.length === 0"
                            class="text-muted-foreground"
                        >
                            This account has never held a Stripe subscription.
                        </p>
                        <ul v-else class="space-y-1.5">
                            <li
                                v-for="subscription in detail.subscriptions"
                                :key="subscription.id"
                                class="flex items-baseline justify-between gap-3"
                            >
                                <span>
                                    {{
                                        subscription.plan?.name ??
                                        'Unknown plan'
                                    }}
                                    <span class="text-muted-foreground">
                                        · {{ subscription.stripe_status }}
                                        · started
                                        {{
                                            dateLabel(subscription.started_at)
                                        }}</span
                                    >
                                </span>
                                <span class="shrink-0 text-muted-foreground">
                                    {{
                                        subscription.ends_at
                                            ? `until ${shortDate(subscription.ends_at)}`
                                            : 'open'
                                    }}
                                </span>
                            </li>
                        </ul>
                    </section>

                    <section aria-label="Credit grants">
                        <h3 class="mb-2 font-medium">Credit grants</h3>
                        <p
                            v-if="detail.grants.length === 0"
                            class="text-muted-foreground"
                        >
                            No credits have been granted.
                        </p>
                        <ul v-else class="space-y-1.5">
                            <li
                                v-for="grant in detail.grants"
                                :key="grant.id"
                                class="flex items-baseline justify-between gap-3"
                            >
                                <span>
                                    {{ grant.type_label }}
                                    <span class="text-muted-foreground">
                                        · expires
                                        {{ shortDate(grant.expires_at) }}</span
                                    >
                                </span>
                                <span class="shrink-0 tabular-nums">
                                    {{ formatCredits(grant.credits_remaining) }}
                                    left
                                </span>
                            </li>
                        </ul>
                    </section>
                </div>

                <DialogClose as-child>
                    <Button type="button" variant="outline">Close</Button>
                </DialogClose>
            </DialogContent>
        </Dialog>
    </div>
</template>
