<script setup lang="ts">
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ChevronLeftIcon, ChevronRightIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { home } from '@/routes';
import type { DailyActivity } from '@/types';

const props = defineProps<{
    activity: DailyActivity;
}>();

/** The tallest bar sets the scale for both series, so neither invents its own. */
const tallest = computed(() =>
    Math.max(
        1,
        ...props.activity.days.flatMap((day) => [
            day.conversations_completed,
            day.reviews_finished,
        ]),
    ),
);

/** How tall one day's bar is, as a percentage of the busiest day. */
function barHeight(count: number): string {
    return `${Math.round((count / tallest.value) * 100)}%`;
}

/** The address of a month, using the same Home route and its month choice. */
function monthUrl(month: string): string {
    return home.url({ query: { month } });
}

/** Move to the month the learner picked, without leaving a stale card behind. */
function changeMonth(event: Event): void {
    const value = (event.target as HTMLInputElement).value;

    if (value === '') {
        return;
    }

    router.get(
        monthUrl(value),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function plural(count: number, one: string, many: string): string {
    return `${count} ${count === 1 ? one : many}`;
}

/** The month's totals in words, never as a single combined score. */
const summary = computed(() => {
    const {
        conversations_completed: conversations,
        reviews_finished: reviews,
    } = props.activity.totals;

    return `In ${props.activity.month.label}, ${plural(conversations, 'conversation was', 'conversations were')} completed and ${plural(reviews, 'review was', 'reviews were')} finished.`;
});

/** A quiet month is described calmly rather than filled with invented bars. */
const emptyMessage = computed(
    () =>
        `No conversations or reviews are recorded for ${props.activity.month.label}. Quiet days are part of the rhythm; this chart will fill in as you practise.`,
);
</script>

<template>
    <Card role="region" aria-labelledby="daily-activity-heading">
        <CardHeader>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <CardTitle id="daily-activity-heading" as="h2">
                        Daily activity
                    </CardTitle>
                    <CardDescription>
                        Conversations completed and reviews finished, day by
                        day. These are two separate measures, never added
                        together.
                    </CardDescription>
                </div>

                <div class="flex items-center gap-2">
                    <Button variant="outline" size="icon-sm" as-child>
                        <Link
                            :href="monthUrl(activity.previous_month)"
                            preserve-scroll
                            aria-label="Show the previous month"
                        >
                            <ChevronLeftIcon aria-hidden="true" />
                        </Link>
                    </Button>

                    <Button
                        v-if="activity.next_month !== null"
                        variant="outline"
                        size="icon-sm"
                        as-child
                    >
                        <Link
                            :href="monthUrl(activity.next_month)"
                            preserve-scroll
                            aria-label="Show the next month"
                        >
                            <ChevronRightIcon aria-hidden="true" />
                        </Link>
                    </Button>
                    <Button
                        v-else
                        variant="outline"
                        size="icon-sm"
                        disabled
                        aria-label="A later month is not available"
                    >
                        <ChevronRightIcon aria-hidden="true" />
                    </Button>

                    <label for="daily-activity-month" class="sr-only">
                        Choose a month and year
                    </label>
                    <input
                        id="daily-activity-month"
                        type="month"
                        :max="activity.current_month"
                        :value="activity.month.key"
                        data-month-picker
                        class="h-8 rounded-lg border border-border bg-background px-2 text-sm focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none dark:bg-input/30"
                        @change="changeMonth"
                    />
                </div>
            </div>
        </CardHeader>

        <CardContent class="grid gap-4">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                <p class="flex items-center gap-1.5">
                    <span
                        class="size-2.5 rounded-sm bg-primary"
                        aria-hidden="true"
                    />
                    <span>Conversations completed</span>
                </p>
                <p class="flex items-center gap-1.5">
                    <span
                        class="size-2.5 rounded-sm bg-primary/40 ring-1 ring-primary/70 ring-inset"
                        aria-hidden="true"
                    />
                    <span>Reviews finished</span>
                </p>
                <p class="ml-auto text-muted-foreground tabular-nums">
                    {{ activity.month.label }}
                </p>
            </div>

            <p class="text-sm text-muted-foreground" aria-live="polite">
                {{ summary }}
            </p>

            <p
                v-if="!activity.has_activity"
                class="rounded-lg border bg-muted/40 p-3 text-sm text-muted-foreground"
            >
                {{ emptyMessage }}
            </p>

            <!--
                A month of day columns scrolls inside this card on a phone, so
                the page itself never scrolls sideways. The bars are decorative;
                the summary above and the table below carry the same values.
            -->
            <div class="-mx-1 overflow-x-auto px-1" data-daily-activity-chart>
                <div class="min-w-[46rem]">
                    <div
                        class="grid gap-1"
                        :style="{
                            gridTemplateColumns: `repeat(${activity.days.length}, minmax(0, 1fr))`,
                        }"
                    >
                        <div
                            v-for="day in activity.days"
                            :key="day.key"
                            :data-day="day.key"
                            class="min-w-0 text-center"
                        >
                            <div
                                class="flex h-28 items-end justify-center gap-0.5"
                                aria-hidden="true"
                            >
                                <div
                                    v-if="day.conversations_completed > 0"
                                    data-series="conversations"
                                    class="w-2 rounded-t-sm bg-primary"
                                    :style="{
                                        height: barHeight(
                                            day.conversations_completed,
                                        ),
                                    }"
                                    :title="`${day.label}: ${day.conversations_completed} completed`"
                                />
                                <div
                                    v-if="day.reviews_finished > 0"
                                    data-series="reviews"
                                    class="w-2 rounded-t-sm bg-primary/40 ring-1 ring-primary/70 ring-inset"
                                    :style="{
                                        height: barHeight(day.reviews_finished),
                                    }"
                                    :title="`${day.label}: ${day.reviews_finished} reviews finished`"
                                />
                            </div>
                            <span
                                class="mt-1 block text-[10px] leading-tight text-muted-foreground tabular-nums"
                            >
                                {{ day.day }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!--
                The same values as plain text for screen readers. The wrapper is
                hidden, not the table: a table's minimum width ignores
                `width: 1px`, so hiding the table itself would still widen the
                page.
            -->
            <div class="sr-only">
                <table>
                    <caption>
                        Daily activity for
                        {{
                            activity.month.label
                        }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Day</th>
                            <th scope="col">Conversations completed</th>
                            <th scope="col">Reviews finished</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="day in activity.days" :key="day.key">
                            <th scope="row">{{ day.label }}</th>
                            <td>{{ day.conversations_completed }}</td>
                            <td>{{ day.reviews_finished }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </CardContent>
    </Card>
</template>
