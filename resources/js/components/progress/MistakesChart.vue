<script setup lang="ts">
import { computed } from 'vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { ProgressMistakeSeries, ProgressMistakes } from '@/types';

const props = defineProps<{
    mistakes: ProgressMistakes;
}>();

/** Whether there is a week to draw, so the chart never invents a trend. */
const hasChart = computed(
    () => props.mistakes.has_data && props.mistakes.series.length > 0,
);

/** The tallest bar sets the scale, so a quiet week still reads as quiet. */
const tallest = computed(() =>
    Math.max(1, ...props.mistakes.series.flatMap((series) => series.weeks)),
);

/** How tall one week's bar is, as a percentage of the tallest week. */
function barHeight(count: number): string {
    return `${Math.round((count / tallest.value) * 100)}%`;
}

/** What was said and its correction, in the order the learner reads it. */
function mistakeText(series: ProgressMistakeSeries): string {
    const said = series.said.trim();
    const correction = series.correction.trim();

    if (said !== '' && correction !== '') {
        return `${said} → ${correction}`;
    }

    return said !== '' ? said : correction;
}

/** A calm sentence that carries the same meaning as the bars. */
const summary = computed(() => {
    const series = props.mistakes.series;
    const weeks = props.mistakes.weeks.length;

    if (series.length === 0 || weeks === 0) {
        return '';
    }

    const top = series[0];
    const count = top.total === 1 ? 'once' : `${top.total} times`;
    const opening =
        series.length === 1
            ? `Showing your most common mistake across the last ${weeks} weeks.`
            : `Showing your ${series.length} most common mistakes across the last ${weeks} weeks.`;

    return `${opening} ${mistakeText(top)} appeared ${count}.`;
});

const emptyMessage = computed(() => {
    if (!props.mistakes.has_any) {
        return 'No session mistakes yet. Mistakes you note in a finished conversation will appear here as you go.';
    }

    return `None of your mistakes were noted in the last ${props.mistakes.weeks.length} weeks. The chart will fill in as you record more sessions.`;
});
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>Mistakes over time</CardTitle>
            <CardDescription>
                Your most common session mistakes in recent weeks. Each mistake
                counts once per question, the same way Collections counts it.
            </CardDescription>
        </CardHeader>

        <CardContent>
            <template v-if="hasChart">
                <p class="text-sm text-muted-foreground">{{ summary }}</p>
                <p
                    v-if="!mistakes.has_trend"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    Only one week has mistakes so far, so there is no trend to
                    read yet. A second week will show how it is changing.
                </p>

                <div class="mt-4 grid grid-cols-6 gap-1" aria-hidden="true">
                    <div
                        v-for="week in mistakes.weeks"
                        :key="week.key"
                        class="truncate text-center text-[10px] text-muted-foreground"
                    >
                        {{ week.short_label }} 
                    </div>
                </div>

                <ul class="mt-2 space-y-4">
                    <li
                        v-for="series in mistakes.series"
                        :key="series.key"
                        class="min-w-0"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <p class="min-w-0 text-sm font-medium break-words">
                                {{ mistakeText(series) }}
                            </p>
                            <p
                                class="shrink-0 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ series.total }}
                                {{ series.total === 1 ? 'time' : 'times' }}
                            </p>
                        </div>

                        <div
                            class="mt-1 grid grid-cols-6 items-end gap-1"
                            aria-hidden="true"
                        >
                            <div
                                v-for="(count, index) in series.weeks"
                                :key="index"
                                class="flex h-10 items-end overflow-hidden rounded-sm bg-muted"
                            >
                                <div
                                    v-if="count > 0"
                                    class="w-full rounded-sm bg-primary"
                                    :style="{ height: barHeight(count) }"
                                    :title="count.toString()"
                                />
                            </div>
                        </div>
                    </li>
                </ul>

                <!-- The same values as plain text for screen readers. -->
                <table class="sr-only">
                    <caption>
                        Mistake appearances by week
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Mistake</th>
                            <th
                                v-for="week in mistakes.weeks"
                                :key="week.key"
                                scope="col"
                            >
                                {{ week.label }}
                            </th>
                            <th scope="col">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="series in mistakes.series" :key="series.key">
                            <th scope="row">{{ mistakeText(series) }}</th>
                            <td
                                v-for="(count, index) in series.weeks"
                                :key="index"
                            >
                                {{ count }}
                            </td>
                            <td>{{ series.total }}</td>
                        </tr>
                    </tbody>
                </table>
            </template>

            <p v-else class="text-sm text-muted-foreground">
                {{ emptyMessage }}
            </p>
        </CardContent>
    </Card>
</template>
