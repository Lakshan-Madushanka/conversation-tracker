<script setup lang="ts">
import { computed } from 'vue';
import { cn } from 'cn';

export type FeedbackTone =
    | 'mistakes'
    | 'vocabulary'
    | 'phrases'
    | 'grammar'
    | 'natural'
    | 'neutral';

const props = withDefaults(
    defineProps<{
        tone?: FeedbackTone;
        count?: number;
    }>(),
    {
        tone: 'neutral',
    },
);

const toneClasses: Record<FeedbackTone, string> = {
    mistakes:
        'border-destructive-border bg-destructive-muted text-destructive',
    vocabulary:
        'border-info-border bg-info-muted text-info-foreground',
    phrases:
        'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-900 dark:bg-violet-950/60 dark:text-violet-300',
    grammar:
        'border-warning-border bg-warning-muted text-warning-foreground',
    natural:
        'border-success-border bg-success-muted text-success-foreground',
    neutral: 'border-border bg-muted text-muted-foreground',
};

const chipClasses = computed(() =>
    cn(
        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium',
        toneClasses[props.tone],
    ),
);
</script>

<template>
    <span :class="chipClasses">
        <span class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        <slot />
        <span v-if="count !== undefined" class="tabular-nums opacity-70">{{
            count
        }}</span>
    </span>
</template>
