<script setup lang="ts">
import { computed } from 'vue';
import {
    CalendarCheckIcon,
    CheckCircle2Icon,
    ListChecksIcon,
} from '@lucide/vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import StatTile from '@/components/StatTile.vue';
import type { ProgressReviewActivity } from '@/types';

const props = defineProps<{
    activity: ProgressReviewActivity;
}>();

/** Any rating at all means there is real activity to show. */
const hasActivity = computed(() => props.activity.items_practised > 0);
</script>

<template>
    <div>
        <div
            v-if="hasActivity"
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4"
        >
            <StatTile
                label="Items practised"
                :value="activity.items_practised"
                :icon="ListChecksIcon"
                hint="Every rating you gave"
            />
            <StatTile
                label="Review days"
                :value="activity.review_days"
                :icon="CalendarCheckIcon"
                hint="Days with at least one rating"
            />
            <StatTile
                label="Reviews finished"
                :value="activity.reviews_finished"
                :icon="CheckCircle2Icon"
                hint="All rated, or finished early"
            />
        </div>

        <Card
            v-else
            role="region"
            aria-labelledby="review-activity-empty-heading"
        >
            <CardHeader>
                <CardDescription>No review sittings yet</CardDescription>
                <CardTitle
                    id="review-activity-empty-heading"
                    as="h3"
                    class="text-base"
                >
                    Your review activity will appear here
                </CardTitle>
            </CardHeader>
            <CardContent>
                <p class="text-sm text-muted-foreground">
                    Each item you rate in a daily, Review a bit more or Quick
                    review is counted here, from sessions and notebooks alike.
                </p>
            </CardContent>
        </Card>
    </div>
</template>
