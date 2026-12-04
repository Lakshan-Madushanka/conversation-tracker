<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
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

const root = ref<HTMLElement | null>(null);
const announcement = ref('');

/** Move focus to the control that replaced the one just used. */
async function focusControl(name: 'play' | 'pause' | 'stop'): Promise<void> {
    await nextTick();
    root.value
        ?.querySelector<HTMLElement>(`[data-speech-control="${name}"]`)
        ?.focus();
}

/** Whether focus was on one of this item's playback controls. */
function focusWasOnPlaybackControl(): boolean {
    const active = document.activeElement;

    return (
        active instanceof HTMLElement &&
        root.value?.contains(active) === true &&
        active.closest('[data-speech-control]') !== null
    );
}

async function startReading(): Promise<void> {
    play();
    await focusControl('pause');
}

async function stopReading(): Promise<void> {
    stop();
    await focusControl('play');
}

watch(playing, (value) => {
    announcement.value = value ? 'Reading aloud.' : 'Reading stopped.';

    // A reading can end on its own, not only from the stop button. If the
    // control under focus is about to disappear, put focus on the play button.
    if (!value && focusWasOnPlaybackControl()) {
        void focusControl('play');
    }
});

watch(paused, (value) => {
    if (!playing.value) {
        return;
    }

    announcement.value = value ? 'Reading paused.' : 'Reading resumed.';
});

watch(highlightUnavailable, (value) => {
    if (value && playing.value) {
        // The toast is announced by the toast region, so the live region here
        // stays quiet rather than saying the same thing twice.
        toast.info('Reading without synchronized word highlighting.');
    }
});

watch(message, (value) => {
    if (value !== '') {
        toast.error(value);
    }
});
</script>

<template>
    <span ref="root" class="inline-flex flex-wrap items-center gap-2">
        <template v-if="playing">
            <Button
                type="button"
                :variant="props.variant"
                :size="props.size"
                class="min-h-11 min-w-11 md:min-h-7 md:min-w-7"
                data-speech-control="pause"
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
                class="min-h-11 min-w-11 md:min-h-7 md:min-w-7"
                data-speech-control="stop"
                :aria-label="`Stop reading: ${props.label}`"
                title="Stop reading"
                @click="stopReading"
            >
                <SquareIcon aria-hidden="true" />
            </Button>
        </template>

        <Button
            v-else-if="available"
            type="button"
            :variant="props.variant"
            :size="props.size"
            class="min-h-11 min-w-11 md:min-h-7 md:min-w-7"
            data-speech-control="play"
            :aria-label="props.label"
            :title="props.label"
            @click="startReading"
        >
            <Volume2Icon aria-hidden="true" />
        </Button>

        <SpeechSpeedControl v-if="available" :variant="props.variant" />

        <span class="sr-only" aria-live="polite">{{ announcement }}</span>
    </span>
</template>
