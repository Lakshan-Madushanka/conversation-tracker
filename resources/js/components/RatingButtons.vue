<script setup lang="ts">
import { CircleXIcon, EqualIcon, ThumbsUpIcon } from '@lucide/vue';
import { cn } from 'cn';
import type { ReviewRating } from '@/types/review';

export type { ReviewRating };

withDefaults(
    defineProps<{
        /** Whether a rating is already on its way to the server. */
        disabled?: boolean;
    }>(),
    {
        disabled: false,
    },
);

const emit = defineEmits<{
    rate: [rating: ReviewRating];
}>();

const options: {
    rating: ReviewRating;
    label: string;
    icon: typeof CircleXIcon;
    classes: string;
}[] = [
    {
        rating: 'hard',
        label: 'Hard',
        icon: CircleXIcon,
        classes:
            'border-destructive-border bg-destructive-muted text-destructive hover:bg-destructive/15 dark:hover:bg-destructive/25',
    },
    {
        rating: 'okay',
        label: 'Okay',
        icon: EqualIcon,
        classes:
            'border-warning-border bg-warning-muted text-warning-foreground hover:bg-warning/20 dark:hover:bg-warning/25',
    },
    {
        rating: 'easy',
        label: 'Easy',
        icon: ThumbsUpIcon,
        classes:
            'border-success-border bg-success-muted text-success-foreground hover:bg-success/20 dark:hover:bg-success/25',
    },
];
</script>

<template>
    <div
        class="grid grid-cols-3 gap-2 sm:gap-3"
        role="group"
        aria-label="How did that go?"
    >
        <button
            v-for="option in options"
            :key="option.rating"
            type="button"
            :disabled="disabled"
            :class="
                cn(
                    'flex cursor-pointer items-center justify-center gap-2 rounded-xl border px-3 py-3 text-sm font-medium transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-60',
                    option.classes,
                )
            "
            @click="emit('rate', option.rating)"
        >
            <component
                :is="option.icon"
                class="size-4 shrink-0"
                aria-hidden="true"
            />
            {{ option.label }}
        </button>
    </div>
</template>
