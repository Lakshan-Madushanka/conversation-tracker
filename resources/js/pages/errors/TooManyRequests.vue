<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { TimerIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { createCountdown } from '@/lib/throttle';
import { home } from '@/routes';

defineOptions({ layout: AppLayout });

const props = defineProps<{
    /** The limiter's own retry window, in seconds. */
    retry_after?: number | string;
}>();

const countdown = createCountdown(Number(props.retry_after ?? 60));

onBeforeUnmount(countdown.stop);

const remaining = countdown.remaining;

const label = computed(() =>
    remaining.value > 0
        ? `Try again in ${remaining.value}s`
        : 'You can try again now.',
);

/** Retry the page the learner was on; the server still owns the wait. */
function retry(): void {
    if (remaining.value > 0) {
        return;
    }

    router.reload();
}
</script>

<template>
    <div class="flex flex-col items-center py-16 text-center">
        <Head title="Too many attempts" />

        <TimerIcon
            class="mb-4 size-12 text-muted-foreground"
            aria-hidden="true"
        />

        <h1 class="text-2xl font-semibold tracking-tight">
            Please wait a moment
        </h1>

        <p class="mt-2 max-w-md text-sm text-muted-foreground">
            Too many attempts came in at once. Wait a few seconds, then try the
            same thing again. Nothing you saved has been lost.
        </p>

        <p
            aria-hidden="true"
            class="mt-4 text-sm text-muted-foreground tabular-nums"
        >
            {{ label }}
        </p>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
            <Button
                size="lg"
                type="button"
                :disabled="remaining > 0"
                @click="retry"
            >
                Try again
            </Button>

            <Button size="lg" variant="outline" as-child>
                <Link :href="home.url()">Go to Home</Link>
            </Button>
        </div>
    </div>
</template>
