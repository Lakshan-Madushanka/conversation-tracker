<script setup lang="ts">
import { InfoIcon } from '@lucide/vue';

/**
 * A plain explanation when read-aloud cannot be offered on this device.
 *
 * The rest of the page keeps working; only the play controls are missing.
 */
defineProps<{
    reason: string;
}>();
</script>

<template>
    <p
        class="flex items-start gap-2 rounded-lg border bg-muted/30 px-3 py-2 text-xs text-muted-foreground"
    >
        <InfoIcon class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
        <span>{{ reason }}</span>
    </p>
</template>
