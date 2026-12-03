import { onBeforeUnmount, ref } from 'vue';
import { stopEphemeralPlayback } from '@/lib/recording';
import {
    beginActiveSpeech,
    clearPaintedWord,
    endActiveSpeech,
    getSpeech,
    isActiveSpeech,
    paintWord,
    projectText,
    revealRange,
    speechChunks,
    supportsWordHighlight,
    type SpeechChunk,
    type TextProjection,
    wordAtOffset,
    wordRanges,
} from '@/lib/speech';
import { useSpeechAvailability } from '@/composables/useSpeechAvailability';
import { useVoicePreference } from '@/composables/useVoicePreference';

/** How long a supported browser may stay silent before the app says why. */
const BOUNDARY_GRACE = 1500;

/**
 * Read an element's saved text aloud, word by word.
 *
 * Nothing starts by itself: `play()` is the only way in, and it is called only
 * from a play button. The element is projected when play starts, so the text
 * is spoken exactly as it is written. Long text is split into parts and the
 * highlight carries on from one part to the next.
 */
export function useSpeechPlayback(getElement: () => HTMLElement | null) {
    const speech = getSpeech();
    const { available, boundaries, reason, voice } = useSpeechAvailability();
    const { rate } = useVoicePreference();

    const playing = ref(false);
    const paused = ref(false);
    const message = ref('');
    const highlightUnavailable = ref(false);

    let session = 0;
    let boundaryTimer: number | null = null;
    let painting = false;

    function clearBoundaryTimer(): void {
        if (boundaryTimer !== null) {
            window.clearTimeout(boundaryTimer);
            boundaryTimer = null;
        }
    }

    /** End the current reading without letting late events restart it. */
    function finish(): void {
        clearBoundaryTimer();
        clearPaintedWord();
        playing.value = false;
        paused.value = false;
        endActiveSpeech(stop);
    }

    /** Stop this reading. An item that is not the active one does nothing. */
    function stop(): void {
        if (isActiveSpeech(stop)) {
            session += 1;
            clearBoundaryTimer();
            speech.stop();
            endActiveSpeech(stop);
        }

        clearPaintedWord();
        playing.value = false;
        paused.value = false;
    }

    /**
     * Hold this reading where it is, with the last spoken word still
     * highlighted. A paused item keeps its place as the one active reading.
     */
    function pause(): void {
        if (!playing.value || paused.value) {
            return;
        }

        speech.pause();
        paused.value = true;
    }

    /** Carry on from the paused word. */
    function resume(): void {
        if (!playing.value || !paused.value) {
            return;
        }

        speech.resume();
        paused.value = false;
    }

    function togglePause(): void {
        if (paused.value) {
            resume();

            return;
        }

        pause();
    }

    function speakChunk(
        index: number,
        token: number,
        chunks: SpeechChunk[],
        projection: TextProjection,
    ): void {
        if (token !== session) {
            return;
        }

        const chunk = chunks[index];

        if (chunk === undefined) {
            finish();

            return;
        }

        const words = wordRanges(chunk.text, chunk.start);

        speech.speak(
            {
                text: chunk.text,
                voice: voice.value,
                rate: rate.value,
            },
            {
                onStart: (): void => {
                    if (token === session) {
                        playing.value = true;
                    }
                },
                onBoundary: (boundary): void => {
                    if (token !== session || !painting) {
                        return;
                    }

                    clearBoundaryTimer();
                    highlightUnavailable.value = false;

                    const word = wordAtOffset(
                        words,
                        chunk.start + boundary.charIndex,
                    );

                    if (word === null) {
                        return;
                    }

                    const range = projection.rangeFor(word.start, word.end);

                    paintWord(range);

                    if (range !== null) {
                        revealRange(range);
                    }
                },
                onEnd: (): void => {
                    if (token !== session) {
                        return;
                    }

                    if (index + 1 < chunks.length) {
                        speakChunk(index + 1, token, chunks, projection);

                        return;
                    }

                    finish();
                },
                onError: (text): void => {
                    if (token !== session) {
                        return;
                    }

                    message.value = text;
                    finish();
                },
            },
        );
    }

    function play(): void {
        if (playing.value) {
            stop();

            return;
        }

        message.value = '';
        highlightUnavailable.value = false;

        const element = getElement();

        if (element === null) {
            return;
        }

        if (!available.value) {
            message.value = reason.value;

            return;
        }

        const projection = projectText(element);
        const chunks = speechChunks(projection.text);

        if (chunks.length === 0) {
            return;
        }

        // Only one thing is audible on the page, so any of the learner's own
        // recording stops before the voice starts.
        stopEphemeralPlayback();
        beginActiveSpeech(stop);

        session += 1;
        const token = session;
        playing.value = true;
        paused.value = false;

        painting = boundaries.value && supportsWordHighlight();
        highlightUnavailable.value = !painting;

        if (painting) {
            // A browser that advertises boundaries but never sends one is
            // told about honestly rather than left looking broken.
            boundaryTimer = window.setTimeout(() => {
                boundaryTimer = null;

                if (token === session && playing.value) {
                    highlightUnavailable.value = true;
                }
            }, BOUNDARY_GRACE);
        }

        speakChunk(0, token, chunks, projection);
    }

    onBeforeUnmount(stop);

    return {
        play,
        stop,
        togglePause,
        playing,
        paused,
        available,
        reason,
        message,
        highlightUnavailable,
        voice,
        boundaries,
    };
}
