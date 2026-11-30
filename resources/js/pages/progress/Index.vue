<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    BookOpenIcon,
    CalendarIcon,
    FlameIcon,
    GraduationCapIcon,
    MessageSquareIcon,
    TypeIcon,
} from '@lucide/vue';
import MistakesChart from '@/components/progress/MistakesChart.vue';
import ReviewActivity from '@/components/progress/ReviewActivity.vue';
import WeeklySummaryCard from '@/components/progress/WeeklySummaryCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatTile from '@/components/StatTile.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { create as sessionsCreate } from '@/routes/sessions';
import type {
    ProgressHighlight,
    ProgressMistakes,
    ProgressNumbers,
    ProgressReviewActivity,
    ProgressWeeklySummary,
} from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<{
    progress: ProgressNumbers;
    mistakes: ProgressMistakes;
    weekly_summary: ProgressWeeklySummary | null;
    highlight: ProgressHighlight | null;
    review_activity: ProgressReviewActivity;
}>();

function dayCount(value: number): string {
    return `${value} ${value === 1 ? 'day' : 'days'}`;
}

const streakHint = computed(() =>
    props.progress.current_streak === 0
        ? 'Complete a conversation to begin'
        : 'Practice days in a row',
);

/** A brand-new learner sees the explanation instead of two empty cards. */
const hasProgress = computed(
    () => props.progress.sessions > 0 || props.progress.practice_days > 0,
);
</script>

<template>
    <div>
        <Head title="Progress" />

        <PageHeader
            title="Progress"
            description="A gentle look at how your practice is adding up."
        />

        <section aria-labelledby="progress-practice-heading">
            <h2
                id="progress-practice-heading"
                class="mb-3 text-sm font-semibold"
            >
                Practice
            </h2>
            <div class="grid grid-cols-2 gap-3 sm:gap-4">
                <StatTile
                    label="Current streak"
                    :value="dayCount(progress.current_streak)"
                    :icon="FlameIcon"
                    :hint="streakHint"
                />
                <StatTile
                    label="Total practice days"
                    :value="progress.practice_days"
                    :icon="CalendarIcon"
                    hint="Days with a complete conversation"
                />
            </div>
        </section>

        <section class="mt-6" aria-labelledby="progress-collected-heading">
            <h2
                id="progress-collected-heading"
                class="mb-3 text-sm font-semibold"
            >
                Collected in sessions
            </h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
                <StatTile
                    label="Sessions"
                    :value="progress.sessions"
                    :icon="MessageSquareIcon"
                    hint="Finished, archived included"
                />
                <StatTile
                    label="Words"
                    :value="progress.words"
                    :icon="TypeIcon"
                />
                <StatTile
                    label="Phrases"
                    :value="progress.phrases"
                    :icon="BookOpenIcon"
                />
                <StatTile
                    label="Grammar"
                    :value="progress.grammar_notes"
                    :icon="GraduationCapIcon"
                />
            </div>
        </section>

        <Card v-if="!hasProgress" class="mt-6">
            <CardHeader>
                <CardDescription>Your progress starts here</CardDescription>
                <CardTitle as="h3" class="text-base">
                    Complete a conversation to see your progress grow
                </CardTitle>
            </CardHeader>
            <CardContent class="grid gap-4">
                <p class="text-sm text-muted-foreground">
                    Your streak and practice days appear once a question has an
                    answer and a natural version, even before you finish the
                    session. Collected words appear after you finish it.
                    Notebook entries are saved separately in Notebooks and are
                    not practice conversations.
                </p>
                <Button class="w-fit" as-child>
                    <Link :href="sessionsCreate.url()">Start a session</Link>
                </Button>
            </CardContent>
        </Card>

        <section v-else aria-labelledby="progress-history-heading">
            <h2 id="progress-history-heading" class="sr-only">
                Mistakes and weekly activity
            </h2>
            <div class="mt-6 grid gap-4">
                <MistakesChart :mistakes="mistakes" />
                <WeeklySummaryCard
                    v-if="weekly_summary !== null"
                    :summary="weekly_summary"
                    :highlight="highlight"
                />
            </div>
        </section>

        <section class="mt-6" aria-labelledby="review-activity-heading">
            <h2 id="review-activity-heading" class="mb-1 text-sm font-semibold">
                Review practice
            </h2>
            <p class="mb-3 text-xs text-muted-foreground">
                Daily, Review a bit more and Quick reviews, all time. These are
                review sittings, separate from session totals and your streak.
            </p>
            <ReviewActivity :activity="review_activity" />
        </section>
    </div>
</template>
