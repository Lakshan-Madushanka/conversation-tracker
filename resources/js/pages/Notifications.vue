<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { CheckCheckIcon, InboxIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import NotificationAlert from '@/components/NotificationAlert.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import AppLayout from '@/layouts/AppLayout.vue';
import { jsonRequest } from '@/lib/http';
import {
    index as notificationsIndex,
    read,
    readAll,
} from '@/routes/notifications';
import type {
    BillingNotification,
    NotificationChip,
    NotificationVariant,
} from '@/types';
import type { LaravelPaginator } from '@/types/types';

defineOptions({ layout: AppLayout });

/**
 * The inbox: every billing notice the account has, newest first, filterable by
 * severity.
 *
 * The filter runs on the server, so the address carries it and a shared or
 * reloaded link opens the same list. The counts beside the chips stay global on
 * purpose: someone reading their errors still needs to know three warnings are
 * waiting behind them.
 *
 * Notices are acknowledged here rather than removed. Dismissing a pinned alert
 * and reading a row are the same write, and both leave the notice in the list so
 * the record of what the learner was told matches the email they received.
 */
const props = defineProps<{
    items: LaravelPaginator<BillingNotification>;
    counts: NotificationChip[];
    filters: { variant: NotificationVariant | null };
}>();

type FilterValue = 'all' | NotificationVariant;

/** Errors first, because that is the filter someone in trouble reaches for. */
const filterOrder: NotificationVariant[] = ['error', 'warning', 'success'];

const selected = ref<FilterValue>(props.filters.variant ?? 'all');

const chips = computed<
    Array<{ value: FilterValue; label: string; count: number }>
>(() => [
    {
        value: 'all',
        label: 'All',
        count: props.counts.reduce((total, chip) => total + chip.count, 0),
    },
    ...filterOrder.flatMap(
        (
            variant,
        ): Array<{ value: FilterValue; label: string; count: number }> => {
            const chip = props.counts.find((each) => each.variant === variant);

            return chip === undefined
                ? []
                : [
                      {
                          value: variant,
                          label: chip.plural_label,
                          count: chip.count,
                      },
                  ];
        },
    ),
]);

/**
 * Whether the listed rows still answer to the chip that is highlighted.
 *
 * A visit for another filter supersedes it, so those rows are not the answer to
 * what was just asked. The list waits for its own response instead of flashing
 * the previous filter's notices.
 */
const awaitingFilter = computed(
    () => (props.filters.variant ?? 'all') !== selected.value,
);

const rows = computed(() => (awaitingFilter.value ? [] : props.items.data));

const unreadOnPage = computed(
    () => rows.value.filter((row) => !row.read).length,
);

const countLabel = computed(() => {
    if (props.items.total === 0) {
        return '';
    }

    const first = props.items.from ?? 0;
    const last = props.items.to ?? 0;

    return `Showing ${first}–${last} of ${props.items.total} notices`;
});

const emptyState = computed(() => {
    const chip = chips.value.find((each) => each.value === selected.value);

    if (selected.value === 'all') {
        return {
            title: 'Nothing to read yet',
            description:
                'Billing and subscription news lands here as it happens.',
        };
    }

    return {
        title: `No ${chip?.label ?? 'notices'}`,
        description: `No ${chip?.label.toLowerCase() ?? ''} notices on this account.`,
    };
});

function isFilterValue(value: unknown): value is FilterValue {
    return (
        value === 'all' ||
        value === 'error' ||
        value === 'warning' ||
        value === 'success'
    );
}

function choose(value: unknown): void {
    if (!isFilterValue(value) || value === selected.value) {
        return;
    }

    selected.value = value;
    visit(value);
}

/**
 * Reads the list again with the chosen filter, keeping the page state so the
 * chips do not flicker back to the server's value mid-visit.
 */
function visit(filter: FilterValue, page = 1): void {
    const query: Record<string, string | number> = {};

    if (filter !== 'all') {
        query.variant = filter;
    }

    if (page > 1) {
        query.page = page;
    }

    router.get(
        notificationsIndex.url({ query }),
        {},
        {
            only: ['items', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

async function acknowledge(id: string): Promise<void> {
    await jsonRequest(read.url(id), { method: 'POST' });

    router.reload({ only: ['items', 'counts'] });
}

async function markAllRead(): Promise<void> {
    await jsonRequest(readAll.url(), { method: 'POST' });

    router.reload({ only: ['items', 'counts'] });
}
</script>

<template>
    <div>
        <Head title="Notifications" />

        <PageHeader
            title="Notifications"
            description="Payment, subscription and plan news for this account, newest first."
        >
            <template #actions>
                <Button
                    v-if="unreadOnPage > 0"
                    type="button"
                    variant="outline"
                    @click="markAllRead"
                >
                    <CheckCheckIcon aria-hidden="true" />
                    Mark all as read
                </Button>
            </template>
        </PageHeader>

        <div
            class="mb-4 flex flex-wrap items-center gap-2"
            role="group"
            aria-label="Filter notices by severity"
        >
            <ToggleGroup
                type="single"
                variant="outline"
                :model-value="selected"
                class="flex-wrap justify-start"
                @update:model-value="choose"
            >
                <ToggleGroupItem
                    v-for="chip in chips"
                    :key="chip.value"
                    :value="chip.value"
                    class="min-h-11 gap-1.5 px-4 text-sm md:min-h-9"
                >
                    {{ chip.label }}
                    <span class="text-muted-foreground tabular-nums">
                        {{ chip.count }}
                    </span>
                </ToggleGroupItem>
            </ToggleGroup>
        </div>

        <p
            v-if="countLabel !== '' && !awaitingFilter"
            class="mb-3 text-sm text-muted-foreground"
            role="status"
            aria-live="polite"
        >
            {{ countLabel }}
            <template v-if="unreadOnPage > 0">
                · {{ unreadOnPage }} unread on this page
            </template>
        </p>

        <div
            v-if="awaitingFilter"
            class="grid gap-3"
            role="status"
            aria-busy="true"
            aria-live="polite"
        >
            <p class="text-sm text-muted-foreground">Loading these notices…</p>
            <div
                v-for="row in 3"
                :key="row"
                class="h-24 animate-pulse rounded-xl bg-muted"
            />
        </div>

        <EmptyState
            v-else-if="rows.length === 0"
            :title="emptyState.title"
            :description="emptyState.description"
            :icon="InboxIcon"
        />

        <template v-else>
            <ul class="grid gap-3" aria-label="Notifications">
                <li v-for="row in rows" :key="row.id">
                    <NotificationAlert
                        :notification="row"
                        dismissible
                        @read="acknowledge"
                        @dismiss="acknowledge"
                    />
                </li>
            </ul>

            <nav
                v-if="items.last_page > 1"
                class="mt-6 flex items-center justify-between gap-3"
                aria-label="Notification pages"
            >
                <Button v-if="items.prev_page_url" as-child variant="outline">
                    <Link :href="items.prev_page_url" preserve-scroll>
                        Older
                    </Link>
                </Button>
                <Button v-else variant="outline" disabled>Older</Button>

                <p class="text-sm text-muted-foreground">
                    Page {{ items.current_page }} of {{ items.last_page }}
                </p>

                <Button v-if="items.next_page_url" as-child variant="outline">
                    <Link :href="items.next_page_url" preserve-scroll>
                        Newer
                    </Link>
                </Button>
                <Button v-else variant="outline" disabled>Newer</Button>
            </nav>
        </template>
    </div>
</template>
