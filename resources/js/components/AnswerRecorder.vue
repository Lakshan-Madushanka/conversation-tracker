<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import {
    LoaderCircleIcon,
    MicIcon,
    PauseIcon,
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
 * Mode never pays for it. The audio still leaves nothing - only the words the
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
    (event: 'transcriptLive', value: string): void;
}>();

const limit = ref(props.timeLimitSeconds);

const {
    phase,
    secondsLeft,
    explanation,
    askReplace,
    inputLevel,
    start,
    stopRecording,
    pauseRecording,
    resumeRecording,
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
    recording: 'pause-recording',
    paused: 'resume-recording',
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
        if (previous === 'playing') {
            return 'Playback stopped.';
        }

        return 'Recording finished. Ready to play back or turn into words.';
    }

    if (value === 'idle') {
        return 'Recording discarded.';
    }

    if (value === 'requesting') {
        return 'Requesting microphone permission.';
    }

    if (value === 'recording') {
        return previous === 'paused' ? 'Recording resumed.' : 'Recording.';
    }

    if (value === 'paused') {
        return 'Recording paused. Your recording is kept.';
    }

    return 'Playing your recording.';
}

watch(phase, (value, previous) => {
    announcement.value = announcementFor(value, previous);

    const followsPermission =
        previous === 'requesting' && value === 'recording';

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
        'The speech model could not load on this device. Check your internet ' +
        'connection (the model downloads once), then try again. Your recording is kept.',
    audio:
        'That recording could not be read as audio. Record again, or type the ' +
        'answer.',
    cancelled: 'The words were not taken from that recording.',
};

const transcribing = ref(false);
const transcribeStage = ref<TranscriptionProgress['stage'] | ''>('');
const transcribeNote = ref('');
const downloadHint = ref(0);
const liveTranscript = ref('');
const liveWorking = ref(false);
const fatalTranscribeError = ref<TranscriptionFailure | null>(null);
let liveTimer: number | null = null;
let liveRun = 0;

const modelDownloading = computed(
    () =>
        transcribeStage.value === 'loading' &&
        (liveWorking.value || transcribing.value),
);
const transcribeBusy = computed(
    () => transcribing.value || modelDownloading.value,
);

const transcribeHint = computed(() => {
    if (transcribeStage.value === 'loading') {
        return downloadHint.value === 0
            ? 'Preparing the speech model on your device...'
            : 'Preparing the speech model on your device. The first download may be about ' +
                  `${downloadHint.value} MB.`;
    }

    if (transcribeStage.value === 'transcribing') {
        return 'Turning your words into text...';
    }

    return '';
});

function startWordTracking(): void {
    transcribing.value = true;
    transcribeNote.value = '';
    transcribeStage.value = 'transcribing';
    announcement.value = 'Turning your recording into words.';
}

async function transcribeBlob(
    blob: Blob,
    options: {
        announce?: boolean;
        trackStage?: boolean;
        isCurrent?: () => boolean;
    } = {},
): Promise<string | null> {
    const {
        announce = true,
        trackStage = true,
        isCurrent = () => true,
    } = options;

    try {
        const { getTranscriber, MODEL_DOWNLOAD_HINT_MB } =
            await import('@/lib/stt');

        downloadHint.value = MODEL_DOWNLOAD_HINT_MB;
        const transcriber = getTranscriber();

        if (!transcriber.isSupported()) {
            const reason: TranscriptionFailure = 'unsupported';
            fatalTranscribeError.value = reason;
            transcribeStage.value = '';
            transcribeNote.value = FAILURES[reason];
            return null;
        }

        const text = await transcriber.transcribe(blob, (progress) => {
            if (trackStage && isCurrent()) {
                transcribeStage.value = progress.stage;
            }
        });

        if (text === '') {
            if (announce) {
                transcribeNote.value =
                    'We could not understand the speech in that recording. Your recording is kept - try again, or type the answer.';
            }

            return '';
        }

        fatalTranscribeError.value = null;
        return text;
    } catch (caught) {
        const reason = failureOf(caught);
        if (reason === 'model' || reason === 'unsupported') {
            fatalTranscribeError.value = reason;
        }
        // Unsupported means this device/browser cannot run it at all.
        // Model means download/load failed (network/cache/etc) and retry may work.
        if (reason === 'unsupported') {
            transcribeStage.value = '';
        }
        const detail = (caught as { detail?: unknown } | null)?.detail;
        const detailText =
            reason === 'model' &&
            typeof detail === 'string' &&
            detail.trim() !== ''
                ? ` (${detail})`
                : '';
        transcribeNote.value = `${FAILURES[reason]}${detailText}`;

        return null;
    }
}

function stopLiveLoop(): void {
    liveRun += 1;
    liveWorking.value = false;
    if (!transcribing.value) {
        transcribeStage.value = '';
    }

    if (liveTimer !== null) {
        window.clearInterval(liveTimer);
        liveTimer = null;
    }
}

async function snapshotBlob(): Promise<Blob | null> {
    const current = take();
    if (current !== null) {
        return current;
    }

    if (phase.value === 'recording' || phase.value === 'paused') {
        const { getRecorder } = await import('@/lib/recording');
        return getRecorder().snapshot();
    }

    return null;
}

async function runLiveTranscription(final: boolean): Promise<void> {
    if (!props.canTranscribe || fatalTranscribeError.value !== null) {
        return;
    }

    const runId = ++liveRun;
    const blob = await snapshotBlob();

    if (blob === null || blob.size === 0) {
        return;
    }

    liveWorking.value = true;
    try {
        const text = await transcribeBlob(blob, {
            announce: final,
            trackStage: final || !transcribing.value,
            isCurrent: () => runId === liveRun,
        });

        if (runId !== liveRun) {
            return;
        }

        if (text === null || text === '') {
            if (text === null && !transcribing.value) {
                transcribeStage.value = '';
            }
            return;
        }

        liveTranscript.value = text;
        emit('transcriptLive', text);

        if (final) {
            announcement.value = 'Your words are in the answer.';
        }
    } finally {
        if (runId === liveRun) {
            liveWorking.value = false;
            if (!transcribing.value) {
                transcribeStage.value = '';
            }
        }
    }
}

function startLiveLoop(): void {
    stopLiveLoop();
    liveTranscript.value = '';

    if (!props.canTranscribe || fatalTranscribeError.value !== null) {
        return;
    }

    // First pass after a short delay so there is audio to parse.
    window.setTimeout(() => {
        if (phase.value === 'recording' && !liveWorking.value) {
            void runLiveTranscription(false);
        }
    }, 1500);

    liveTimer = window.setInterval(() => {
        if (phase.value !== 'recording' || liveWorking.value) {
            return;
        }

        void runLiveTranscription(false);
    }, 4000);
}

function isRecorded(): boolean {
    return phase.value === 'recorded';
}

async function finishAndTranscribe(): Promise<void> {
    if (transcribing.value) {
        return;
    }

    transcribeNote.value = '';
    fatalTranscribeError.value = null;

    if (!props.canTranscribe) {
        transcribeNote.value =
            "Speech-to-text is available in AI Mode only. This answer is not in AI Mode, so the recording can't be converted to words on this device.";
        return;
    }

    stopLiveLoop();

    if (phase.value === 'recording' || phase.value === 'paused') {
        stopRecording();

        for (let attempt = 0; attempt < 60; attempt += 1) {
            if (isRecorded()) {
                break;
            }

            await new Promise((resolve) => window.setTimeout(resolve, 50));
        }
    }

    const blob = take();

    if (blob === null) {
        transcribeNote.value =
            'No recording was found to turn into words. Record again, or type the answer.';

        return;
    }

    startWordTracking();

    try {
        const text = await transcribeBlob(blob, {
            announce: true,
            trackStage: true,
        });

        if (text === null || text === '') {
            return;
        }

        liveTranscript.value = text;
        emit('transcriptLive', text);
        emit('transcript', text);
        announcement.value = 'Your words are in the answer.';
    } finally {
        transcribing.value = false;
        transcribeStage.value = '';
    }
}

watch(phase, (value, previous) => {
    if (value === 'recording' && previous !== 'paused') {
        startLiveLoop();
    }

    if (value === 'paused') {
        stopLiveLoop();
        void runLiveTranscription(false);
    }

    if (
        value === 'recorded' &&
        (previous === 'recording' || previous === 'paused')
    ) {
        stopLiveLoop();
    }

    if (value === 'idle') {
        stopLiveLoop();
        liveTranscript.value = '';
        fatalTranscribeError.value = null;
    }

    // Keep transcription errors visible; clear only stale notes when there is no fatal error.
    if (transcribeNote.value !== '' && fatalTranscribeError.value === null) {
        transcribeNote.value = '';
    }
});

onBeforeUnmount(() => {
    stopLiveLoop();
});

function failureOf(caught: unknown): TranscriptionFailure {
    const reason = (caught as { reason?: unknown } | null)?.reason;

    return typeof reason === 'string' && reason in FAILURES
        ? (reason as TranscriptionFailure)
        : 'model';
}

const speaking = computed(
    () => phase.value === 'recording' && inputLevel.value > 0.06,
);
const waveBars = computed(() => {
    const level = phase.value === 'recording' ? inputLevel.value : 0;

    return [0.35, 0.7, 1, 0.8, 0.45].map((weight) => {
        const base = 6;
        const lift = 18 * level * weight;

        return `${Math.round(base + lift)}px`;
    });
});
</script>

<template>
    <div ref="root" class="space-y-2">
        <RecordingUnavailableNote
            v-if="settled && !available"
            :reason="reason"
        />

        <template v-else>
            <RecordingUnavailableNote
                v-if="!props.canTranscribe"
                reason="Speech-to-text is available in AI Mode only for this answer. Turn AI Mode on to convert recordings into words."
            />
            <div
                class="flex flex-wrap items-center gap-2"
                :class="{ 'opacity-60': phase === 'requesting' }"
            >
                <span
                    v-if="phase === 'recording' || phase === 'paused'"
                    class="inline-flex items-center gap-2 text-sm font-medium"
                    :class="
                        phase === 'recording'
                            ? 'text-destructive'
                            : 'text-muted-foreground'
                    "
                >
                    <span
                        class="size-2.5 shrink-0 rounded-full"
                        :class="
                            phase === 'recording'
                                ? 'bg-destructive motion-safe:animate-pulse'
                                : 'bg-muted-foreground/60'
                        "
                        aria-hidden="true"
                    />
                    <span aria-hidden="true">{{
                        phase === 'paused' ? 'Paused' : 'Recording'
                    }}</span>
                    <span class="text-xs text-muted-foreground tabular-nums">
                        {{ formatRecordTime(secondsLeft) }} left
                    </span>
                </span>

                <span
                    v-if="phase === 'recording' || phase === 'paused'"
                    class="inline-flex items-end gap-0.5 self-center"
                    aria-hidden="true"
                    :title="speaking ? 'Hearing your voice' : 'Listening'"
                >
                    <span
                        v-for="(height, index) in waveBars"
                        :key="index"
                        class="w-1 rounded-full transition-[height,opacity] duration-75"
                        :class="
                            phase === 'paused'
                                ? 'bg-muted-foreground/35'
                                : speaking
                                  ? 'bg-destructive/80'
                                  : 'bg-destructive/35'
                        "
                        :style="{
                            height,
                            opacity: phase === 'paused' ? 0.45 : 1,
                        }"
                    />
                </span>

                <Button
                    v-if="phase === 'idle' || phase === 'requesting'"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="min-h-11 gap-1.5 md:min-h-7"
                    data-recorder-control="record"
                    :disabled="phase === 'requesting' || modelDownloading"
                    :aria-label="
                        phase === 'requesting'
                            ? `Requesting microphone for ${props.label}`
                            : props.label
                    "
                    :title="props.label"
                    @click="startRecording"
                >
                    <LoaderCircleIcon
                        v-if="modelDownloading"
                        class="animate-spin"
                        aria-hidden="true"
                    />
                    <MicIcon v-else class="size-4" aria-hidden="true" />
                    {{
                        phase === 'requesting'
                            ? 'Waiting...'
                            : modelDownloading
                              ? 'Downloading model...'
                              : 'Record'
                    }}
                </Button>

                <template v-else-if="phase === 'recording'">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="pause-recording"
                        :aria-label="`Pause recording: ${props.label}`"
                        title="Pause recording"
                        @click="pauseRecording"
                    >
                        <PauseIcon class="size-4" aria-hidden="true" />
                        Pause
                    </Button>

                    <Button
                        v-if="props.canTranscribe"
                        type="button"
                        variant="default"
                        size="sm"
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="finish-transcribe"
                        :disabled="transcribing"
                        :aria-label="`Finish and turn recording into words: ${props.label}`"
                        title="Finish recording and add words to your answer"
                        @click="finishAndTranscribe"
                    >
                        <LoaderCircleIcon
                            v-if="transcribing"
                            class="animate-spin"
                            aria-hidden="true"
                        />
                        <TextIcon v-else class="size-4" aria-hidden="true" />
                        {{
                            transcribing
                                ? 'Turning into words...'
                                : 'Finish & add words'
                        }}
                    </Button>

                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="stop"
                        :aria-label="`Stop recording: ${props.label}`"
                        title="Stop recording"
                        @click="
                            props.canTranscribe
                                ? finishAndTranscribe()
                                : stopRecording()
                        "
                    >
                        <SquareIcon class="size-4" aria-hidden="true" />
                        Stop
                    </Button>
                </template>

                <template v-else-if="phase === 'paused'">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="resume-recording"
                        :aria-label="`Resume recording: ${props.label}`"
                        title="Resume recording"
                        @click="resumeRecording"
                    >
                        <MicIcon class="size-4" aria-hidden="true" />
                        Resume
                    </Button>

                    <Button
                        v-if="props.canTranscribe"
                        type="button"
                        variant="default"
                        size="sm"
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="finish-transcribe"
                        :disabled="transcribeBusy"
                        :aria-label="`Finish and turn recording into words: ${props.label}`"
                        title="Finish recording and add words to your answer"
                        @click="finishAndTranscribe"
                    >
                        <LoaderCircleIcon
                            v-if="transcribeBusy"
                            class="animate-spin"
                            aria-hidden="true"
                        />
                        <TextIcon v-else class="size-4" aria-hidden="true" />
                        {{
                            modelDownloading
                                ? 'Downloading model...'
                                : transcribing
                                  ? 'Turning into words...'
                                  : 'Finish & add words'
                        }}
                    </Button>

                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        class="min-h-11 gap-1.5 md:min-h-7"
                        data-recorder-control="stop"
                        :aria-label="`Stop recording: ${props.label}`"
                        title="Stop recording"
                        @click="
                            props.canTranscribe
                                ? finishAndTranscribe()
                                : stopRecording()
                        "
                    >
                        <SquareIcon class="size-4" aria-hidden="true" />
                        Stop
                    </Button>
                </template>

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
                    v-if="props.canTranscribe && phase === 'recorded'"
                    type="button"
                    variant="default"
                    size="sm"
                    class="min-h-11 gap-1.5 md:min-h-7"
                    data-recorder-control="transcribe"
                    :disabled="transcribeBusy"
                    aria-label="Add these words to my answer"
                    title="Turn the recording into words, on this device"
                    @click="finishAndTranscribe"
                >
                    <LoaderCircleIcon
                        v-if="transcribeBusy"
                        class="animate-spin"
                        aria-hidden="true"
                    />
                    <TextIcon v-else class="size-4" aria-hidden="true" />
                    {{
                        modelDownloading
                            ? 'Downloading model...'
                            : transcribing
                              ? 'Turning into words...'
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
                v-if="
                    props.canTranscribe &&
                    (phase === 'recording' || phase === 'paused') &&
                    !transcribing
                "
                class="text-xs text-muted-foreground"
                aria-live="polite"
            >
                <template v-if="liveWorking"
                    >Listening and turning speech into words on this
                    device...</template
                >
                <template v-else-if="phase === 'paused'"
                    >Recording paused. Resume, or finish to turn it into
                    words.</template
                >
                <template v-else
                    >Listening. Your words will appear in the answer while you
                    speak.</template
                >
            </p>

            <div
                v-if="
                    props.canTranscribe &&
                    liveTranscript !== '' &&
                    (phase === 'recording' || phase === 'paused')
                "
                class="rounded-lg border bg-muted/20 px-3 py-2 text-sm"
            >
                <p class="mb-1 text-xs font-medium text-muted-foreground">
                    Live words (on this device)
                </p>
                <p class="whitespace-pre-wrap">{{ liveTranscript }}</p>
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
