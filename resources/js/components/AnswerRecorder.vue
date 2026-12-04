<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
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

const root = ref<HTMLElement | null>(null);
const announcement = ref('');

/** Whether the permission request began from the record control. */
let permissionStartedFromRecord = false;

/** The control that should hold focus in each phase. */
const focusByPhase: Record<typeof phase.value, string> = {
    idle: 'record',
    requesting: 'record',
    recording: 'stop',
    recorded: 'play',
    playing: 'stop-playback',
};

function focusWasOnRecorderControl(): boolean {
    const active = document.activeElement;

    return (
        active instanceof HTMLElement &&
        root.value?.contains(active) === true &&
        active.closest('[data-recorder-control]') !== null
    );
}

/** Remember who started the microphone request before its button disables. */
function startRecording(): void {
    permissionStartedFromRecord =
        document.activeElement instanceof HTMLElement &&
        root.value?.contains(document.activeElement) === true;

    start();
}

async function focusForPhase(value: typeof phase.value): Promise<void> {
    await nextTick();
    root.value
        ?.querySelector<HTMLElement>(
            `[data-recorder-control="${focusByPhase[value]}"]`,
        )
        ?.focus();
}

function announcementFor(
    value: typeof phase.value,
    previous: typeof phase.value | undefined,
): string {
    if (value === 'recorded') {
        return previous === 'playing'
            ? 'Playback stopped.'
            : 'Recording stopped. Ready to play back.';
    }

    if (value === 'idle') {
        return 'Recording discarded.';
    }

    if (value === 'requesting') {
        return 'Requesting microphone permission.';
    }

    if (value === 'recording') {
        return 'Recording.';
    }

    return 'Playing your recording.';
}

watch(phase, (value, previous) => {
    announcement.value = announcementFor(value, previous);

    // Permission can take focus away while the button is disabled. When the
    // microphone starts after asking, the stop button is put under focus.
    const followsPermission =
        previous === 'requesting' && value === 'recording';

    // A refused prompt leaves the page in focus, so put the learner back on
    // the record button rather than at the top of the document.
    const permissionWasRefused =
        previous === 'requesting' &&
        value === 'idle' &&
        permissionStartedFromRecord &&
        document.activeElement === document.body;

    if (
        followsPermission ||
        permissionWasRefused ||
        focusWasOnRecorderControl()
    ) {
        void focusForPhase(value);
    }
});

watch(explanation, (value) => {
    if (value !== '') {
        announcement.value = value;
    }
});
</script>

<template>
    <div ref="root" class="space-y-2">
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
                    class="min-h-11 gap-1.5 md:min-h-7"
                    data-recorder-control="record"
                    :disabled="phase === 'requesting'"
                    :aria-label="
                        phase === 'requesting'
                            ? `Requesting microphone for ${props.label}`
                            : props.label
                    "
                    :title="props.label"
                    @click="startRecording"
                >
                    <MicIcon class="size-4" aria-hidden="true" />
                    {{ phase === 'requesting' ? 'Waiting…' : 'Record' }}
                </Button>

                <Button
                    v-else-if="phase === 'recording'"
                    type="button"
                    variant="destructive"
                    size="sm"
                    class="min-h-11 gap-1.5 md:min-h-7"
                    data-recorder-control="stop"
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
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="play"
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
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="rerecord"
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
                        class="min-h-11 gap-1.5 text-muted-foreground md:min-h-7"
                        data-recorder-control="discard"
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
                    class="min-h-11 gap-1.5 md:min-h-7"
                    data-recorder-control="stop-playback"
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
                    class="min-h-11 md:min-h-7"
                    data-recorder-control="replace"
                    aria-label="Replace the existing recording and start a new one"
                    @click="confirmReplace"
                >
                    Replace and record
                </Button>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="min-h-11 md:min-h-7"
                    data-recorder-control="keep"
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
