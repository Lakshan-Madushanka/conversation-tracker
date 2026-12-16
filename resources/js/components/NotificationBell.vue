<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { BellIcon } from '@lucide/vue';
import { useDocumentVisibility } from '@vueuse/core';
import NotificationAlert from '@/components/NotificationAlert.vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { jsonRequest } from '@/lib/http';
import {
    index as notificationsIndex,
    read,
    recent,
    summary,
} from '@/routes/notifications';
import type { BillingNotification, NotificationSummary } from '@/types';

/**
 * The learner's unread tally, with a preview of the newest notices.
 *
 * The bell polls the summary on its own rather than carrying unread counts in a
 * shared prop, so a screen that never shows a notice pays nothing for one. It
 * polls only while the document is visible: a background tab cannot read anything,
 * and opening the popover refreshes the list anyway.
 */
const POLL_MS = 60_000;

const open = ref(false);
const unread = ref(0);
const items = ref<BillingNotification[]>([]);
const loadingPreview = ref(false);

const badgeLabel = computed(() =>
    unread.value > 9 ? '9+' : String(unread.value),
);

const triggerLabel = computed(() =>
    unread.value === 0
        ? 'Notifications'
        : `Notifications, ${unread.value} unread`,
);

async function loadSummary(): Promise<void> {
    try {
        const response = await jsonRequest(summary.url());

        if (!response.ok) {
            return;
        }

        const payload = (await response.json()) as NotificationSummary;

        unread.value = payload.unread_count;
    } catch {
        // A failed poll leaves the last known count standing.
    }
}

async function loadPreview(): Promise<void> {
    loadingPreview.value = true;

    try {
        const response = await jsonRequest(recent.url());

        if (!response.ok) {
            return;
        }

        const payload = (await response.json()) as {
            items: BillingNotification[];
        };

        items.value = payload.items;
    } catch {
        // The full inbox still has everything when the preview cannot be read.
    } finally {
        loadingPreview.value = false;
    }
}

async function acknowledge(id: string): Promise<void> {
    items.value = items.value.map((item) =>
        item.id === id ? { ...item, read: true } : item,
    );

    try {
        await jsonRequest(read.url(id), { method: 'POST' });
    } finally {
        void loadSummary();
    }
}

let timer: number | undefined;

function startPolling(): void {
    if (timer !== undefined) {
        return;
    }

    timer = window.setInterval(loadSummary, POLL_MS);
}

function stopPolling(): void {
    if (timer === undefined) {
        return;
    }

    window.clearInterval(timer);
    timer = undefined;
}

const visibility = useDocumentVisibility();

function onOpenChange(value: boolean): void {
    open.value = value;

    if (value) {
        void loadPreview();
        void loadSummary();
    }
}

watch(
    visibility,
    (state) => {
        if (state === 'visible') {
            startPolling();
            void loadSummary();

            return;
        }

        stopPolling();
    },
    { immediate: true },
);

onBeforeUnmount(stopPolling);
</script>

<template>
    <Popover :modal="false" @update:open="onOpenChange">
        <PopoverTrigger as-child>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                class="relative"
                :aria-label="triggerLabel"
                :title="triggerLabel"
            >
                <BellIcon aria-hidden="true" />
                <span
                    v-if="unread > 0"
                    class="absolute -top-0.5 -right-0.5 min-w-4 rounded-full bg-primary px-1 text-[0.625rem] font-semibold text-primary-foreground tabular-nums"
                    aria-hidden="true"
                >
                    {{ badgeLabel }}
                </span>
            </Button>
        </PopoverTrigger>

        <PopoverContent align="end" class="w-[min(92vw,22rem)] p-0">
            <div
                class="flex items-center justify-between gap-2 border-b px-3 py-2"
            >
                <h2 class="text-sm font-semibold">Notifications</h2>
                <Link
                    :href="notificationsIndex.url()"
                    class="text-sm underline underline-offset-3"
                >
                    View all
                </Link>
            </div>

            <div
                v-if="loadingPreview"
                class="grid gap-2 p-3"
                role="status"
                aria-busy="true"
            >
                <p class="text-sm text-muted-foreground">Loading…</p>
                <div
                    v-for="row in 3"
                    :key="row"
                    class="h-16 animate-pulse rounded-lg bg-muted"
                />
            </div>

            <p
                v-else-if="items.length === 0"
                class="px-3 py-6 text-center text-sm text-muted-foreground"
            >
                Nothing to read yet.
            </p>

            <ul v-else class="grid gap-2 p-3" aria-label="Latest notifications">
                <li v-for="item in items" :key="item.id">
                    <NotificationAlert
                        :notification="item"
                        compact
                        @read="acknowledge"
                    />
                </li>
            </ul>
        </PopoverContent>
    </Popover>
</template>
