<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import {
    LoaderCircleIcon,
    MicIcon,
    SquareIcon,
    TextIcon,
    Trash2Icon,
    Volume2Icon,
} from '@lucide/vue';
import RecordingUnavailableNote from '@/components/RecordingUnavailableNote.vue';
import { Button } from '@/components/ui/button';
import { useAnswerRecording } from '@/composables/useAnswerRecording';
import { useRecordingAvailability } from '@/composables/useRecordingAvailability';
import {
    DEFAULT_RECORDING_LIMIT_SECONDS,
    formatRecordTime,
} from '@/lib/recording';
import type { TranscriptionFailure, TranscriptionProgress } from '@/lib/stt';

/**
 * The learner's spoken attempt for one answer, for this visit only.
 *
 * One press asks for the microphone and starts recording; the take stays in
 * memory, plays back through the same control, and is discarded on leaving the
 * page. Nothing here touches the saved answer, autosave, or any request.
 *
 * Inside AI Mode, the learner can also ask for the words: the take is handed to
 * the on-device Whisper model, which is loaded lazily so a learner outside AI
 * Mode never pays for it. The audio still leaves nothing — only the words the
 * learner keeps go anywhere, and they go into the answer field.
 */
const props = withDefaults(
    defineProps<{
        /** The action name a screen reader hears, such as "Record an answer to question 1". */
        label: string;
        /** Keeps the take alive across step changes within the same visit. */
        storageKey?: string;
        timeLimitSeconds?: number;
        /** Whether AI Mode offers to turn this take into words on the device. */
        canTranscribe?: boolean;
    }>(),
    {
        storageKey: undefined,
        timeLimitSeconds: DEFAULT_RECORDING_LIMIT_SECONDS,
        canTranscribe: false,
    },
);

const emit = defineEmits<{
    (event: 'transcript', value: string): void;
}>();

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
    take,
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

const FAILURES: Record<TranscriptionFailure, string> = {
    unsupported:
        'This browser cannot turn spoken answers into words on this device. ' +
        'Your recording still plays back, and you can type the answer.',
    model:
        'The speech model could not load on this device. Your recording is ' +
        'kept — try again, or type the answer.',
    audio:
        'That recording could not be read as audio. Record again, or type the ' +
        'answer.',
    cancelled: 'The words were not taken from that recording.',
};

const transcribing = ref(false);
const transcribeStage = ref<TranscriptionProgress['stage'] | ''>('');
const transcribeNote = ref('');
const downloadHint = ref(0);

/** What the wait is for, in the learner's own words. */
const transcribeHint = computed(() => {
    if (transcribeStage.value === 'loading') {
        return downloadHint.value === 0
            ? 'Preparing the speech model on your device...'
            : `Preparing the speech model on your device. The first download may be about ${downloadHint.value} MB.`;
    }

    if (transcribeStage.value === 'transcribing') {
        return 'Turning your words into text…';
    }

    return '';
});

function startWordTracking(): void {
    transcribing.value = true;
    transcribeNote.value = '';
    transcribeStage.value = 'transcribing';
    announcement.value = 'Turning your recording into words.';
}

/** Ask the on-device model for the words, and hand them to the answer field. */
async function toWords(): Promise<void> {
    const blob = take();

    if (blob === null || transcribing.value) {
        return;
    }

    startWordTracking();

    try {
        // Loaded on the press, so a learner outside AI Mode never downloads it.
        const { getTranscriber, MODEL_DOWNLOAD_HINT_MB } =
            await import('@/lib/stt');

        downloadHint.value = MODEL_DOWNLOAD_HINT_MB;

        const transcriber = getTranscriber();

        if (!transcriber.isSupported()) {
            transcribeNote.value = FAILURES.unsupported;

            return;
        }

        const text = await transcriber.transcribe(blob, (progress) => {
            transcribeStage.value = progress.stage;
        });

        if (text === '') {
            transcribeNote.value =
                'Nothing could be heard in that recording. Record again, or type the answer.';

            return;
        }

        emit('transcript', text);
        announcement.value = 'Your words are in the answer.';
    } catch (caught) {
        transcribeNote.value = FAILURES[failureOf(caught)];
    } finally {
        transcribing.value = false;
        transcribeStage.value = '';
    }
}

/** The adapter's own kind of failure, or the model when it named none. */
function failureOf(caught: unknown): TranscriptionFailure {
    const reason = (caught as { reason?: unknown } | null)?.reason;

    return typeof reason === 'string' && reason in FAILURES
        ? (reason as TranscriptionFailure)
        : 'model';
}

let transcribeOnStop = false;

function stopAndTranscribe(): void {
    transcribeOnStop = props.canTranscribe;
    stopRecording();
}

watch(phase, (value) => {
    transcribeNote.value = '';
    if (value === 'recorded' && transcribeOnStop) {
        transcribeOnStop = false;
        void toWords();
    } else if (value === 'idle') {
        transcribeOnStop = false;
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
                    @click="stopAndTranscribe"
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

                <!-- The words come from the model on this device, into the
                    answer field, and only when AI Mode is switched on. -->
                <Button
                    v-if="props.canTranscribe && phase === 'recorded'"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="min-h-11 gap-1.5 md:min-h-7"
                    data-recorder-control="transcribe"
                    :disabled="transcribing"
                    aria-label="Add these words to my answer"
                    title="Turn the recording into words, on this device"
                    @click="toWords"
                >
                    <LoaderCircleIcon
                        v-if="transcribing"
                        class="animate-spin"
                        aria-hidden="true"
                    />
                    <TextIcon v-else class="size-4" aria-hidden="true" />
                    {{
                        transcribing
                            ? 'Taking your words…'
                            : 'Add these words to my answer'
                    }}
                </Button>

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

            <p
                v-if="transcribeHint !== ''"
                class="flex items-center gap-2 text-xs text-muted-foreground"
                role="status"
            >
                {{ transcribeHint }}
                <LoaderCircleIcon
                    class="size-4 shrink-0 animate-spin motion-reduce:animate-none"
                    aria-hidden="true"
                />
            </p>

            <RecordingUnavailableNote
                v-if="transcribeNote !== ''"
                :reason="transcribeNote"
            />

            <RecordingUnavailableNote
                v-if="explanation !== ''"
                :reason="explanation"
            />
        </template>

        <span class="sr-only" aria-live="polite">{{ announcement }}</span>
    </div>
</template>
