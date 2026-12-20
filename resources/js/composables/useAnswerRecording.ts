import { computed, onBeforeUnmount, ref, type Ref } from 'vue';
import {
    DEFAULT_RECORDING_LIMIT_SECONDS,
    dropEphemeralTake,
    fetchEphemeralTake,
    getRecorder,
    playEphemeralTake,
    recordSecondsLeft,
    stopEphemeralPlayback,
    storeEphemeralTake,
    type RecordingFailure,
} from '@/lib/recording';
import { stopActiveSpeech } from '@/lib/speech';

const EXPLANATIONS: Record<RecordingFailure, string> = {
    denied:
        'Microphone access was blocked. Allow the microphone in your ' +
        'browser settings to record, or keep answering by typing.',
    'no-hardware': 'No microphone was found on this device.',
    unsupported: 'This browser cannot record audio.',
    insecure:
        'Recording needs a secure (HTTPS) address, so it is unavailable here.',
    interrupted: 'The recording was interrupted and nothing was kept.',
    unknown: 'The recording could not be made.',
};

/**
 * The learner's spoken attempt for one answer, for this visit only.
 *
 * The states are the whole story: idle, requesting, recording, paused,
 * recorded, playing. The audio is an in-memory blob behind an object URL, so
 * it never touches the server, autosave, or any stored content. Leaving the
 * page, refreshing, or closing the tab drops it with the page.
 */
export function useAnswerRecording(options: {
    timeLimitSeconds?: Ref<number> | number;
    storageKey?: Ref<string | undefined>;
}) {
    const storageKey = options.storageKey;

    // Asked for at each use, so the one selection point stays the only switch.
    const recorder = () => getRecorder();
    const timeLimit = () =>
        typeof options.timeLimitSeconds === 'object'
            ? options.timeLimitSeconds.value
            : (options.timeLimitSeconds ?? DEFAULT_RECORDING_LIMIT_SECONDS);

    const phase = ref<
        'idle' | 'requesting' | 'recording' | 'paused' | 'recorded' | 'playing'
    >('idle');
    const elapsedSeconds = ref(0);
    const explanation = ref('');
    const askReplace = ref(false);
    const inputLevel = ref(0);

    let blob: Blob | null = fetchEphemeralTake(storageKey?.value ?? '') ?? null;
    let audio: HTMLAudioElement | null = null;

    if (blob !== null) {
        phase.value = 'recorded';
    }

    function hasTake(): boolean {
        return blob !== null;
    }

    function clearTake(): void {
        const key = storageKey?.value;

        if (key !== undefined && key !== '') {
            dropEphemeralTake(key);
        }

        blob = null;
    }

    function holdTake(next: Blob): void {
        blob = next;

        const key = storageKey?.value;

        if (key !== undefined && key !== '') {
            storeEphemeralTake(key, next);
        }
    }

    function stopRecording(): void {
        if (phase.value === 'recording' || phase.value === 'paused') {
            recorder().stop();
        }
    }

    function failWith(failure: RecordingFailure): void {
        phase.value = hasTake() ? 'recorded' : 'idle';
        explanation.value = EXPLANATIONS[failure];
        inputLevel.value = 0;
    }

    function noteIfPermissionBlocked(failure: RecordingFailure): void {
        if (failure !== 'denied') {
            return;
        }

        // A browser that says the permission is still granted has simply not
        // been asked for this page; the prompt itself stays the honest answer.
        void recorder()
            .permissionState()
            .then((state) => {
                if (state === 'denied') {
                    explanation.value = EXPLANATIONS.denied;
                }
            });
    }

    function handlers() {
        return {
            onStarted: (): void => {
                stopEphemeralPlayback();
                stopActiveSpeech();
                elapsedSeconds.value = 0;
                phase.value = 'recording';
                explanation.value = '';
                inputLevel.value = 0;
            },
            onTick: (elapsed: number): void => {
                elapsedSeconds.value = elapsed;
            },
            onLimit: (): void => {
                recorder().stop();
            },
            onLevel: (level: number): void => {
                inputLevel.value = level;
            },
            onPaused: (): void => {
                if (phase.value === 'recording') {
                    phase.value = 'paused';
                }
            },
            onResumed: (): void => {
                if (phase.value === 'paused') {
                    phase.value = 'recording';
                }
            },
            onInterrupted: (): void => {
                clearTake();
                elapsedSeconds.value = 0;
                inputLevel.value = 0;
                phase.value = 'idle';
                explanation.value = EXPLANATIONS.interrupted;
            },
            onError: (failure: RecordingFailure): void => {
                failWith(failure);
                noteIfPermissionBlocked(failure);
            },
            onStopped: (take: Blob): void => {
                elapsedSeconds.value = 0;
                inputLevel.value = 0;
                holdTake(take);
                phase.value = 'recorded';
            },
        };
    }

    function start(): void {
        if (
            phase.value === 'requesting' ||
            phase.value === 'recording' ||
            phase.value === 'paused'
        ) {
            return;
        }

        explanation.value = '';

        if (hasTake()) {
            askReplace.value = true;

            return;
        }

        phase.value = 'requesting';
        recorder().start(timeLimit(), handlers());
    }

    function confirmReplace(): void {
        askReplace.value = false;
        phase.value = 'requesting';
        recorder().start(timeLimit(), handlers());
    }

    function cancelReplace(): void {
        askReplace.value = false;
    }

    function discard(): void {
        if (phase.value === 'playing') {
            audio?.pause();
        }

        if (phase.value === 'recording' || phase.value === 'paused') {
            recorder().discard();
        }

        clearTake();
        audio = null;
        inputLevel.value = 0;
        elapsedSeconds.value = 0;
        phase.value = 'idle';
    }

    function pauseRecording(): void {
        if (phase.value === 'recording') {
            recorder().pause();
        }
    }

    function resumeRecording(): void {
        if (phase.value === 'paused') {
            recorder().resume();
        }
    }

    function take(): Blob | null {
        return blob;
    }

    function play(): void {
        if (blob === null) {
            return;
        }

        // Only one thing is audible on the page, so any reading stops first.
        stopActiveSpeech();

        audio = playEphemeralTake(blob, (): void => {
            if (phase.value === 'playing') {
                phase.value = 'recorded';
            }
        });
        phase.value = 'playing';
    }

    function stopPlayback(): void {
        audio?.pause();

        if (phase.value === 'playing') {
            phase.value = 'recorded';
        }
    }

    const secondsLeft = computed(() =>
        recordSecondsLeft(timeLimit(), elapsedSeconds.value),
    );

    onBeforeUnmount(() => {
        stopRecording();
        stopPlayback();

        if (storageKey?.value === undefined || storageKey.value === '') {
            clearTake();
        }
    });

    return {
        phase,
        elapsedSeconds,
        secondsLeft,
        explanation,
        askReplace,
        inputLevel,
        hasTake: computed(hasTake),
        take,
        start,
        stopRecording,
        pauseRecording,
        resumeRecording,
        confirmReplace,
        cancelReplace,
        discard,
        play,
        stopPlayback,
    };
}
