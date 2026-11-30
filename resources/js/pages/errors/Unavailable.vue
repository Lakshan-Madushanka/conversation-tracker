<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { RefreshCwIcon } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { home } from '@/routes';

defineOptions({ layout: AppLayout });

defineProps<{
    /** The failed response's status, kept for a calm, honest message. */
    status?: number;
}>();

/** Retry the page the learner was on, without inventing placeholder numbers. */
function retry(): void {
    router.reload();
}
</script>

<template>
    <div class="mx-auto max-w-xl py-10 text-center">
        <Head title="Page unavailable" />

        <PageHeader
            title="We couldn’t load this right now"
            description="Your saved practice is safe. Check your connection and try again."
        />

        <div class="flex flex-wrap justify-center gap-3">
            <Button size="lg" type="button" @click="retry">
                <RefreshCwIcon aria-hidden="true" />
                Try again
            </Button>
            <Button size="lg" variant="outline" as-child>
                <Link :href="home.url()">Go to Home</Link>
            </Button>
        </div>

        <p class="mt-6 text-xs text-muted-foreground">
            <template v-if="status">
                The page returned status {{ status }}.
            </template>
            No progress numbers are shown until the page loads again.
        </p>
    </div>
</template>
