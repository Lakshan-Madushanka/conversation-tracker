<script setup lang="ts">
import { ref, watch } from 'vue';
import { MicIcon, SquareIcon, Trash2Icon, Volume2Icon } from '@lucide/vue';
import RecordingUnavailableNote from '@/components/RecordingUnavailableNote.vue';
import { Button } from '@/components/ui/button';
import { useAnswerRecording } from '@/composables/useAnswerRecording';
import { useRecordingAvailability } from '@/composables/useRecordingAvailability';
import {
    DEFAULT_RECORDING_LIMIT_SECONDS,
    formatRecordTime,
} from '@/lib/recording';

/**
 * The learner's spoken attempt for one answer, for this visit only.
 *
 * One press asks for the microphone and starts recording; the take stays in
 * memory, plays back through the same control, and is discarded on leaving the
 * page. Nothing here touches the saved answer, autosave, or any request.
 */
const props = withDefaults(
    defineProps<{
        /** The action name a screen reader hears, such as "Record an answer to question 1". */
        label: string;
        /** Keeps the take alive across step changes within the same visit. */
        storageKey?: string;
        timeLimitSeconds?: number;
    }>(),
    {
        storageKey: undefined,
        timeLimitSeconds: DEFAULT_RECORDING_LIMIT_SECONDS,
    },
);

const limit = ref(props.timeLimitSeconds);

const {
    phase,
    secondsLeft,
    explanation,
    askReplace,
    start,
    stopRecording,
    confirmReplace,
    cancelReplace,
    discard,
    play,
    stopPlayback,
} = useAnswerRecording({
    timeLimitSeconds: limit,
    storageKey: ref(props.storageKey),
});

const { available, reason, settled } = useRecordingAvailability();

const announcement = ref('');

watch(phase, (value) => {
    const announcements: Record<typeof value, string> = {
        idle: 'Recording discarded.',
        requesting: 'Requesting microphone permission.',
        recording: 'Recording.',
        recorded: 'Recording stopped. Ready to play back.',
        playing: 'Playing your recording.',
    };

    announcement.value = announcements[value];
});

watch(explanation, (value) => {
    if (value !== '') {
        announcement.value = value;
    }
});
</script>

<template>
    <div class="space-y-2">
        <RecordingUnavailableNote
            v-if="settled && !available"
            :reason="reason"
        />

        <template v-else>
            <div
                class="flex flex-wrap items-center gap-2"
                :class="{ 'opacity-60': phase === 'requesting' }"
            >
                <!-- The live microphone: an indicator plus the time still
                    allowed, so an accidental recording always shows its end. -->
                <span
                    v-if="phase === 'recording'"
                    class="inline-flex items-center gap-2 text-sm font-medium text-destructive"
                >
                    <span
                        class="size-2.5 shrink-0 rounded-full bg-destructive motion-safe:animate-pulse"
                        aria-hidden="true"
                    />
                    <span aria-hidden="true">Recording</span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{ formatRecordTime(secondsLeft) }} left
                    </span>
                </span>

                <Button
                    v-if="phase === 'idle' || phase === 'requesting'"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="gap-1.5"
                    :disabled="phase === 'requesting'"
                    :aria-label="
                        phase === 'requesting'
                            ? `Requesting microphone for ${props.label}`
                            : props.label
                    "
                    :title="props.label"
                    @click="start"
                >
                    <MicIcon class="size-4" aria-hidden="true" />
                    {{ phase === 'requesting' ? 'Waiting…' : 'Record' }}
                </Button>

                <Button
                    v-else-if="phase === 'recording'"
                    type="button"
                    variant="destructive"
                    size="sm"
                    class="gap-1.5"
                    :aria-label="`Stop recording: ${props.label}`"
                    title="Stop recording"
                    @click="stopRecording"
                >
                    <SquareIcon class="size-4" aria-hidden="true" />
                    Stop
                </Button>

                <template v-else-if="phase === 'recorded'">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="gap-1.5"
                        :aria-label="`Play your recording: ${props.label}`"
                        title="Play your recording"
                        @click="play"
                    >
                        <Volume2Icon class="size-4" aria-hidden="true" />
                        Play
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="gap-1.5"
                        :aria-label="`Record again: ${props.label}`"
                        title="Record again"
                        @click="start"
                    >
                        <MicIcon class="size-4" aria-hidden="true" />
                        Re-record
                    </Button>

                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="gap-1.5 text-muted-foreground"
                        :aria-label="`Discard recording: ${props.label}`"
                        title="Discard recording"
                        @click="discard"
                    >
                        <Trash2Icon class="size-4" aria-hidden="true" />
                        Discard
                    </Button>
                </template>

                <Button
                    v-else-if="phase === 'playing'"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="gap-1.5"
                    :aria-label="`Stop playback: ${props.label}`"
                    title="Stop playback"
                    @click="stopPlayback"
                >
                    <SquareIcon class="size-4" aria-hidden="true" />
                    Stop
                </Button>
            </div>

            <!-- A replacement is deliberate: cancelling keeps the take whole. -->
            <div
                v-if="askReplace"
                class="flex flex-wrap items-center gap-2 rounded-lg border bg-muted/30 px-3 py-2 text-sm"
                role="group"
                aria-label="Replace the existing recording?"
            >
                <span>You already have a recording for this answer.</span>

                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    aria-label="Replace the existing recording and start a new one"
                    @click="confirmReplace"
                >
                    Replace and record
                </Button>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label="Keep the existing recording"
                    @click="cancelReplace"
                >
                    Keep existing
                </Button>
            </div>

            <RecordingUnavailableNote
                v-if="explanation !== ''"
                :reason="explanation"
            />
        </template>

        <span class="sr-only" aria-live="polite">{{ announcement }}</span>
    </div>
</template>
