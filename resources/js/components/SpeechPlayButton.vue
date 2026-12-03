<script setup lang="ts">
import { ref, watch } from 'vue';
import { PauseIcon, PlayIcon, SquareIcon, Volume2Icon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import SpeechSpeedControl from '@/components/SpeechSpeedControl.vue';
import { useSpeechPlayback } from '@/composables/useSpeechPlayback';

/**
 * The visible way into read-aloud for one piece of saved text.
 *
 * It never starts on its own. The element to read is found only when the
 * learner presses the button, so the text spoken is what is on the page at
 * that moment. The same control stops the reading.
 */
const props = withDefaults(
    defineProps<{
        /** The action name a screen reader hears, such as "Read the answer aloud". */
        label: string;
        /** Finds the element whose readable text should be spoken. */
        target: () => HTMLElement | null;
        variant?:
            | 'default'
            | 'outline'
            | 'secondary'
            | 'ghost'
            | 'destructive'
            | 'link';
        size?:
            | 'default'
            | 'xs'
            | 'sm'
            | 'lg'
            | 'icon'
            | 'icon-xs'
            | 'icon-sm'
            | 'icon-lg';
    }>(),
    {
        variant: 'ghost',
        size: 'icon-sm',
    },
);

const {
    play,
    stop,
    togglePause,
    playing,
    paused,
    available,
    message,
    highlightUnavailable,
} = useSpeechPlayback(() => props.target());

const announcement = ref('');

watch(playing, (value) => {
    announcement.value = value ? 'Reading aloud.' : 'Reading stopped.';
});

watch(paused, (value) => {
    if (!playing.value) {
        return;
    }

    announcement.value = value ? 'Reading paused.' : 'Reading resumed.';
});

watch(highlightUnavailable, (value) => {
    if (value && playing.value) {
        const notice = 'Reading without synchronized word highlighting.';

        announcement.value = notice;
        toast.info(notice);
    }
});

watch(message, (value) => {
    if (value !== '') {
        announcement.value = value;
        toast.error(value);
    }
});
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-2">
        <template v-if="playing">
            <Button
                type="button"
                :variant="props.variant"
                :size="props.size"
                :aria-label="
                    paused
                        ? `Resume reading: ${props.label}`
                        : `Pause reading: ${props.label}`
                "
                :title="paused ? 'Resume reading' : 'Pause reading'"
                @click="togglePause"
            >
                <PlayIcon v-if="paused" aria-hidden="true" />
                <PauseIcon v-else aria-hidden="true" />
            </Button>

            <Button
                type="button"
                :variant="props.variant"
                :size="props.size"
                :aria-label="`Stop reading: ${props.label}`"
                title="Stop reading"
                @click="stop"
            >
                <SquareIcon aria-hidden="true" />
            </Button>
        </template>

        <Button
            v-else-if="available"
            type="button"
            :variant="props.variant"
            :size="props.size"
            :aria-label="props.label"
            :title="props.label"
            @click="play"
        >
            <Volume2Icon aria-hidden="true" />
        </Button>

        <SpeechSpeedControl v-if="available" :variant="props.variant" />

        <span class="sr-only" aria-live="polite">{{ announcement }}</span>
    </span>
</template>
