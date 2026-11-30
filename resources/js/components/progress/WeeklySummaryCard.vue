<script setup lang="ts">
import { computed } from 'vue';
import { SparklesIcon } from '@lucide/vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { ProgressHighlight, ProgressWeeklySummary } from '@/types';

const props = defineProps<{
    summary: ProgressWeeklySummary;
    highlight: ProgressHighlight | null;
}>();

const isCurrent = computed(() => props.summary.week.is_current);

/** “This week” only when the summary really covers the current week. */
const kicker = computed(() =>
    isCurrent.value ? 'This week' : 'Most recent week with a finished session',
);

/** The week the summary covers, in the same words on every screen. */
const weekLabel = computed(() => props.summary.week.label);

const period = computed(() => (isCurrent.value ? 'this week' : 'that week'));

function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

const stats = computed(() => [
    {
        label: 'Sessions',
        value: props.summary.sessions,
        hint: 'Finished, archived included',
    },
    { label: 'Words', value: props.summary.words, hint: 'Collected' },
    { label: 'Phrases', value: props.summary.phrases, hint: 'Collected' },
    {
        label: 'Grammar points',
        value: props.summary.grammar_notes,
        hint: 'Collected',
    },
]);

/** What the mistake count did, without claiming anything was fixed. */
const mistakeText = computed(() => {
    const current = props.summary.mistake_appearances;
    const previous = props.summary.previous_mistake_appearances;
    const appearances = plural(current, 'time', 'times');

    if (previous === null) {
        return current === 0
            ? `No mistakes were noted ${period.value}.`
            : `Mistakes were noted ${appearances} ${period.value}.`;
    }

    const before = plural(previous, 'time', 'times');

    if (current < previous) {
        return `Mistakes were noted ${appearances} ${period.value}, down from ${before} the week before.`;
    }

    if (current > previous) {
        return `Mistakes were noted ${appearances} ${period.value}, up from ${before} the week before.`;
    }

    return `Mistakes were noted ${appearances} ${period.value}, the same as the week before.`;
});

/** One honest win, worded from the measure that produced it. */
const highlightText = computed(() => {
    const highlight = props.highlight;

    if (highlight === null) {
        return '';
    }

    switch (highlight.kind) {
        case 'weekly_mistakes_down':
            // The week's total across every mistake, not one recurring mistake.
            return `Mistakes appeared ${plural(highlight.current, 'time', 'times')} ${period.value}, down from ${plural(highlight.previous, 'time', 'times')} the week before.`;
        case 'longest_streak':
            return `Your longest streak so far is ${plural(highlight.days, 'day', 'days')}.`;
        case 'busiest_week':
            return `Your busiest week so far had ${plural(highlight.sessions, 'finished session', 'finished sessions')} (${highlight.week.label}).`;
    }
});
</script>

<template>
    <Card role="region" aria-labelledby="weekly-summary-heading">
        <CardHeader>
            <CardDescription>{{ kicker }}</CardDescription>
            <CardTitle id="weekly-summary-heading" as="h3">
                {{ weekLabel }}
            </CardTitle>
        </CardHeader>

        <CardContent class="grid gap-4">
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div
                    v-for="stat in stats"
                    :key="stat.label"
                    class="rounded-lg border p-3"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ stat.label }}
                    </dt>
                    <dd
                        class="mt-1 text-xl font-semibold tracking-tight break-words tabular-nums"
                    >
                        <span class="block">{{ stat.value }}</span>
                        <span
                            class="mt-0.5 block text-[11px] font-normal text-muted-foreground"
                        >
                            {{ stat.hint }}
                        </span>
                    </dd>
                </div>
            </dl>

            <p class="text-sm text-muted-foreground">
                {{ mistakeText }}
            </p>

            <p
                v-if="highlight !== null"
                class="flex items-start gap-2 rounded-lg border bg-muted/40 p-3 text-sm"
            >
                <SparklesIcon
                    class="mt-0.5 size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <span class="min-w-0">{{ highlightText }}</span>
            </p>
        </CardContent>
    </Card>
</template>
