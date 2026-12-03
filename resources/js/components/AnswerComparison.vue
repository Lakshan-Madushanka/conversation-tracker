<script setup lang="ts">
import { computed } from 'vue';
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import SpeechPlayButton from '@/components/SpeechPlayButton.vue';
import { useSpeechAvailability } from '@/composables/useSpeechAvailability';

/**
 * The learner's spoken attempt beside the saved natural answer.
 *
 * Each side has its own visible label and control, nothing starts by itself,
 * and only one side is audible at a time because the recording and speech
 * controls stop each other. The learner judges the comparison; no verdict or
 * rating is produced here.
 */
const props = defineProps<{
    /** The action name a screen reader hears for the recorder. */
    label: string;
    /** Keeps the take alive across step changes within the same visit. */
    storageKey?: string;
    /** The saved natural answer to speak; absent when there is none. */
    naturalAnswerTarget?: () => HTMLElement | null;
}>();

const { available } = useSpeechAvailability();

const hasNaturalAnswer = computed(
    () => props.naturalAnswerTarget !== undefined,
);

function naturalAnswer(): HTMLElement | null {
    return props.naturalAnswerTarget?.() ?? null;
}
</script>

<template>
    <div class="space-y-2">
        <div
            v-if="hasNaturalAnswer"
            class="flex flex-col gap-3 rounded-lg border bg-muted/20 p-3 sm:flex-row sm:items-start sm:gap-6"
            role="group"
            :aria-label="
                available
                    ? 'Compare the recording with the natural answer'
                    : 'Your recording'
            "
        >
            <div class="min-w-0 flex-1 space-y-1.5">
                <p
                    class="text-xs font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Your recording
                </p>
                <AnswerRecorder
                    :label="props.label"
                    :storage-key="props.storageKey"
                />
            </div>

            <div v-if="available" class="min-w-0 flex-1 space-y-1.5">
                <p
                    class="text-xs font-medium tracking-wider text-muted-foreground uppercase"
                >
                    Natural answer
                </p>
                <SpeechPlayButton
                    label="Read the natural answer aloud"
                    :target="naturalAnswer"
                    variant="outline"
                    size="sm"
                />
            </div>
        </div>

        <AnswerRecorder
            v-else
            :label="props.label"
            :storage-key="props.storageKey"
        />
    </div>
</template>
