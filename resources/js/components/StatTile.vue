<script setup lang="ts">
import { computed, type Component } from 'vue';
import { cn } from 'cn';

const props = defineProps<{
    label: string;
    value: string | number;
    icon?: Component;
    hint?: string;
    tone?: 'default' | 'destructive';
}>();

const isDestructive = computed(() => props.tone === 'destructive');
</script>

<template>
    <div class="min-w-0 rounded-xl border bg-card p-4">
        <div class="flex items-center justify-between gap-2">
            <p class="min-w-0 text-sm break-words text-muted-foreground">
                {{ label }}
            </p>
            <component
                :is="icon"
                v-if="icon"
                class="size-4 shrink-0"
                :class="
                    isDestructive ? 'text-destructive' : 'text-muted-foreground'
                "
                aria-hidden="true"
            />
        </div>

        <p
            class="mt-2 text-2xl font-semibold tracking-tight break-words tabular-nums"
            :class="isDestructive ? 'text-destructive' : undefined"
        >
            {{ value }}
        </p>
        <p v-if="hint" class="mt-1 text-xs text-muted-foreground">
            {{ hint }}
        </p>
    </div>
</template>
