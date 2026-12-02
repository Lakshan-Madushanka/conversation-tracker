<script setup lang="ts">
import { useId } from 'vue';
import { ArrowUpRightIcon } from '@lucide/vue';
import SpeechPlayButton from '@/components/SpeechPlayButton.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DELETED_ITEM_NOTE, DELETED_LABEL } from '@/lib/custom-review';
import { shortDate } from '@/lib/format';
import type {
    CustomReviewAttemptHistoryData,
    CustomReviewAttemptItemData,
} from '@/types';

const props = defineProps<{ attempt: CustomReviewAttemptHistoryData }>();

/** Unique ids keep read-aloud working when this list is shown twice. */
const idPrefix = `review-attempt-${useId()}`;

function itemTarget(index: number): () => HTMLElement | null {
    return () => document.getElementById(`${idPrefix}-${index}`);
}

/** Where the item came from, as the review's own page words it. */
function sourceLabel(item: CustomReviewAttemptItemData): string {
    const date = item.session_date === null ? '' : shortDate(item.session_date);

    return [item.topic, date].filter((piece) => piece !== '').join(' · ');
}

/** The attempt's own answer for the item, never the item's current state. */
function stateLabel(item: CustomReviewAttemptItemData): string {
    if (item.state === 'rated') {
        return item.rating_label ?? 'Rated';
    }

    return item.state === 'skipped' ? 'Skipped' : 'Not rated';
}
</script>

<template>
    <ul class="grid gap-3">
        <li
            v-for="(item, index) in props.attempt.items"
            :key="item.id"
            class="grid gap-1 border-b pb-3 last:border-b-0 last:pb-0"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Badge variant="secondary">{{ item.kind_label }}</Badge>
                <Badge v-if="item.deleted" variant="outline">
                    {{ DELETED_LABEL }}
                </Badge>
                <span class="text-xs text-muted-foreground">
                    {{ stateLabel(item) }}
                </span>
            </div>

            <p v-if="item.deleted" class="text-xs text-muted-foreground">
                {{ DELETED_ITEM_NOTE }}
            </p>

            <div class="flex items-start justify-between gap-2">
                <p
                    :id="`${idPrefix}-${index}`"
                    class="text-sm break-words whitespace-pre-line"
                >
                    {{ item.text }}
                </p>

                <SpeechPlayButton
                    v-if="!item.deleted && item.text.trim() !== ''"
                    class="shrink-0"
                    :label="`Read item ${index + 1} aloud`"
                    :target="itemTarget(index)"
                />
            </div>

            <p
                v-if="sourceLabel(item) !== ''"
                class="text-xs text-muted-foreground"
            >
                {{ sourceLabel(item) }}
            </p>

            <Button
                v-if="item.href"
                variant="ghost"
                size="sm"
                class="min-h-11 justify-self-start md:min-h-9"
                as-child
            >
                <a :href="item.href" target="_blank" rel="noopener noreferrer">
                    <ArrowUpRightIcon aria-hidden="true" />
                    See original session
                    <span class="sr-only"> (opens in a new tab)</span>
                </a>
            </Button>
        </li>
    </ul>
</template>
