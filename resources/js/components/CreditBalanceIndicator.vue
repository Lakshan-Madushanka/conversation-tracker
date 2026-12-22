<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { CoinsIcon } from '@lucide/vue';
import { formatCredits } from '@/lib/format';
import { index as billingIndex } from '@/routes/billing';

const props = withDefaults(
    defineProps<{ balance: string; compact?: boolean }>(),
    { compact: false },
);

const balance = ref(props.balance);

watch(
    () => props.balance,
    (value) => {
        balance.value = value;
    },
);

function updateBalance(event: Event): void {
    const value: unknown = (event as CustomEvent<unknown>).detail;

    if (typeof value === 'string') {
        balance.value = value;
    }
}

onMounted(() =>
    window.addEventListener('credit-balance-updated', updateBalance),
);
onUnmounted(() =>
    window.removeEventListener('credit-balance-updated', updateBalance),
);
</script>

<template>
    <Link
        :href="billingIndex.url()"
        :aria-label="
            compact ? `Credit balance: ${formatCredits(balance)}` : undefined
        "
        :title="
            compact ? `Credit balance: ${formatCredits(balance)}` : undefined
        "
        class="flex items-center rounded-lg border border-sidebar-border bg-sidebar-accent/40 text-sidebar-foreground transition-colors outline-none hover:bg-sidebar-accent focus-visible:ring-3 focus-visible:ring-ring/50"
        :class="compact ? 'size-10 justify-center' : 'gap-3 px-3 py-2.5'"
    >
        <span
            class="flex size-8 shrink-0 items-center justify-center rounded-md bg-info-muted text-info"
        >
            <CoinsIcon class="size-4" aria-hidden="true" />
        </span>
        <span v-if="!compact" class="min-w-0">
            <span class="block text-xs text-muted-foreground"
                >Credit balance</span
            >
            <span class="block truncate text-sm font-semibold tabular-nums">
                {{ formatCredits(balance) }}
            </span>
        </span>
    </Link>
</template>
