<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import NotificationAlert from '@/components/NotificationAlert.vue';
import { jsonRequest } from '@/lib/http';
import { read, summary } from '@/routes/notifications';
import type { BillingNotification, NotificationSummary } from '@/types';

/**
 * The notices that must not be missed: unread alerts, pinned above every screen.
 *
 * Only a handful of events raise an alert — a failed payment, a plan the learner
 * is subscribed to changing, a price move that could not sync — and the server has
 * already collapsed repeats of the same condition into one row. Dismissing a
 * banner marks that notice and its copies read, so the same banner cannot return.
 *
 * The app shell survives an Inertia visit, so the alerts are re-read when the
 * address changes rather than only on a full page load: a failure that happens
 * while the learner is browsing shows up the next time they move.
 */
const alerts = ref<BillingNotification[]>([]);
const reading = ref(false);

async function load(): Promise<void> {
    if (reading.value) {
        return;
    }

    reading.value = true;

    try {
        const response = await jsonRequest(summary.url());

        if (!response.ok) {
            return;
        }

        const payload = (await response.json()) as NotificationSummary;

        alerts.value = payload.alerts;
    } catch {
        // A failed read leaves the banners that are already up standing.
    } finally {
        reading.value = false;
    }
}

async function dismiss(id: string): Promise<void> {
    alerts.value = alerts.value.filter((alert) => alert.id !== id);

    try {
        await jsonRequest(read.url(id), { method: 'POST' });
    } finally {
        void load();
    }
}

/** The banners follow the learner across an Inertia visit, not just a reload. */
const stopFollowing = router.on('navigate', () => {
    void load();
});

onBeforeUnmount(stopFollowing);

void load();
</script>

<template>
    <div v-if="alerts.length > 0" class="mb-4 grid gap-3">
        <NotificationAlert
            v-for="alert in alerts"
            :key="alert.id"
            :notification="alert"
            dismissible
            @dismiss="dismiss"
            @read="dismiss"
        />
    </div>
</template>
