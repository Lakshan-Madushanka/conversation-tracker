<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { PauseIcon, PlayIcon, SquareIcon, Volume2Icon } from '@lucide/vue';
import SpeechSpeedControl from '@/components/SpeechSpeedControl.vue';
import SpeechUnavailableNote from '@/components/SpeechUnavailableNote.vue';
import { Button } from '@/components/ui/button';
import { useAvatarStyle } from '@/composables/useAvatarStyle';
import { useSpeechAvailability } from '@/composables/useSpeechAvailability';
import { useVoicePreference } from '@/composables/useVoicePreference';
import { avatarAssetFor, createAvatar, type AvatarHandle } from '@/lib/avatar';
import { stopEphemeralPlayback } from '@/lib/recording';
import {
    beginActiveSpeech,
    endActiveSpeech,
    estimateWordSchedule,
    getSpeech,
    isActiveSpeech,
    wordAtOffset,
    wordIndexAt,
    wordRanges,
    type WordHighlightSource,
    type WordRange,
    type WordTiming,
} from '@/lib/speech';

/**
 * The avatar that says one sentence, lighting the words as it speaks.
 *
 * Nothing here loads until a learner presses play: the avatar library is imported
 * inside `createAvatar`, and the model is fetched by that library. A learner without
 * Premium never sees this component, and so never pays either download.
 *
 * Where the browser cannot draw WebGL or has no usable voice, the sentence is still
 * shown and the reason is said once. The words are highlighted from the browser's own
 * boundary events where they arrive, and from the character-count estimate where they
 * do not, which is the behaviour the Phase 5 prototype proved out.
 */
const props = defineProps<{
    /** The sentence to say. Replacing it stops the current reading. */
    text: string;
    /** What is being read, for a screen reader: "the tutor’s question". */
    label: string;
}>();

const emit = defineEmits<{
    (event: 'readingEnded'): void;
}>();

/** A short delay before the estimate takes over from a silent boundary API. */
const BOUNDARY_GRACE_MS = 600;

interface Segment {
    text: string;
    wordIndex: number | null;
}

type Phase = 'idle' | 'playing' | 'paused';
type AvatarState = 'idle' | 'loading' | 'ready' | 'error';

const { style } = useAvatarStyle();
const { rate } = useVoicePreference();
const { available, boundaries, reason, voice } = useSpeechAvailability();

const stage = ref<HTMLElement | null>(null);
const phase = ref<Phase>('idle');
const source = ref<'idle' | WordHighlightSource>('idle');
const activeWord = ref<number | null>(null);
const schedule = ref<WordTiming[]>([]);
const notice = ref('');
const webgl = ref<boolean | null>(null);
const avatarState = ref<AvatarState>('idle');
const avatarError = ref('');

const asset = computed(() => avatarAssetFor(style.value));
const playing = computed(() => phase.value !== 'idle');
const paused = computed(() => phase.value === 'paused');

/** The sentence cut into words and the gaps between them, for the highlight. */
const segments = computed<Segment[]>(() => {
    const text = props.text;
    const parts: Segment[] = [];
    let cursor = 0;

    for (const [index, word] of wordRanges(text).entries()) {
        if (word.start > cursor) {
            parts.push({
                text: text.slice(cursor, word.start),
                wordIndex: null,
            });
        }

        parts.push({
            text: text.slice(word.start, word.end),
            wordIndex: index,
        });
        cursor = word.end;
    }

    if (cursor < text.length) {
        parts.push({ text: text.slice(cursor), wordIndex: null });
    }

    return parts;
});

let avatar: AvatarHandle | null = null;
let session = 0;
let startedAt = 0;
let pausedAt: number | null = null;
let graceTimer: number | null = null;
let estimateTimer: number | null = null;
let words: WordRange[] = [];
let unmounted = false;

function clearTimers(): void {
    if (graceTimer !== null) {
        window.clearTimeout(graceTimer);
        graceTimer = null;
    }

    if (estimateTimer !== null) {
        window.clearTimeout(estimateTimer);
        estimateTimer = null;
    }
}

function detectWebgl(): boolean {
    try {
        const canvas = document.createElement('canvas');

        return (
            canvas.getContext('webgl2') !== null ||
            canvas.getContext('webgl') !== null
        );
    } catch {
        return false;
    }
}

/** Light this word and move the mouth, unless another reading already did. */
function setActiveWord(index: number, token: number): void {
    if (token !== session || activeWord.value === index) {
        return;
    }

    activeWord.value = index;

    const word = words[index];
    const timing = schedule.value[index];

    if (word === undefined || timing === undefined) {
        return;
    }

    avatar?.speakWord(
        props.text.slice(word.start, word.end),
        Math.max(120, timing.end - timing.start),
    );
}

function scheduleEstimate(token: number): void {
    if (token !== session || phase.value !== 'playing') {
        return;
    }

    const elapsed = performance.now() - startedAt;
    const index = wordIndexAt(schedule.value, elapsed);

    if (index !== null) {
        setActiveWord(index, token);
    }

    const next = schedule.value[index === null ? 0 : index + 1];

    if (next === undefined) {
        return;
    }

    estimateTimer = window.setTimeout(
        () => {
            estimateTimer = null;
            scheduleEstimate(token);
        },
        Math.max(8, next.start - elapsed),
    );
}

function startGraceTimer(token: number): void {
    if (graceTimer !== null) {
        window.clearTimeout(graceTimer);
    }

    graceTimer = window.setTimeout(() => {
        graceTimer = null;

        if (token === session && source.value === 'pending') {
            source.value = 'estimate';

            scheduleEstimate(token);
        }
    }, BOUNDARY_GRACE_MS);
}

async function ensureAvatar(): Promise<void> {
    if (avatar !== null || avatarState.value === 'loading') {
        return;
    }

    if (webgl.value !== true) {
        avatarState.value = 'error';
        avatarError.value =
            'This browser cannot draw the 3D avatar. The question and the word highlighting still work.';

        return;
    }

    if (stage.value === null) {
        return;
    }

    avatarState.value = 'loading';
    avatarError.value = '';

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    try {
        const created = await createAvatar({
            container: stage.value,
            asset: asset.value,
            reducedMotion,
        });

        // The learner moved on while the model loaded.
        if (unmounted || phase.value === 'idle') {
            created.dispose();
            avatarState.value = 'idle';

            return;
        }

        avatar = created;
        avatarState.value = 'ready';

        if (phase.value === 'playing') {
            avatar.beginSpeech();
        }
    } catch {
        if (unmounted) {
            return;
        }

        avatarState.value = 'error';
        avatarError.value =
            'The 3D avatar could not load on this device. The question and the word highlighting still work.';
    }
}

function endReading(): void {
    clearTimers();
    endActiveSpeech(stop);
    avatar?.endSpeech();
    phase.value = 'idle';
    pausedAt = null;
    activeWord.value = null;
    source.value = 'idle';
}

function play(): boolean {
    if (props.text.trim() === '') {
        return false;
    }

    if (!available.value) {
        notice.value = reason.value;

        return false;
    }

    if (phase.value !== 'idle') {
        stop();
    }

    notice.value = '';
    words = wordRanges(props.text);
    schedule.value = estimateWordSchedule(props.text, rate.value);
    activeWord.value = null;
    source.value = boundaries.value ? 'pending' : 'estimate';
    phase.value = 'playing';
    pausedAt = null;
    session += 1;

    const token = session;
    startedAt = performance.now();

    // One thing is audible at a time, so a take the learner was listening to ends first.
    stopEphemeralPlayback();
    beginActiveSpeech(stop);
    void ensureAvatar();

    getSpeech().speak(
        { text: props.text, voice: voice.value, rate: rate.value },
        {
            onStart: (): void => {
                if (token !== session) {
                    return;
                }

                startedAt = performance.now();
                avatar?.beginSpeech();

                if (boundaries.value) {
                    startGraceTimer(token);

                    return;
                }

                scheduleEstimate(token);
            },
            onBoundary: (boundary): void => {
                if (token !== session) {
                    return;
                }

                // Boundaries that arrive after the estimate took over are ignored,
                // because two sources would fight over the same highlight.
                if (source.value === 'estimate') {
                    return;
                }

                if (graceTimer !== null) {
                    window.clearTimeout(graceTimer);
                    graceTimer = null;
                }

                source.value = 'boundary';

                const word = wordAtOffset(words, boundary.charIndex);

                if (word === null) {
                    return;
                }

                const index = words.indexOf(word);

                if (index >= 0) {
                    setActiveWord(index, token);
                }
            },
            onEnd: (): void => {
                if (token !== session) {
                    return;
                }

                endReading();
                emit('readingEnded');
            },
            onError: (text): void => {
                if (token !== session) {
                    return;
                }

                endReading();
                notice.value = text;
                emit('readingEnded');
            },
        },
    );

    return true;
}

function togglePause(): void {
    if (phase.value === 'idle') {
        return;
    }

    if (phase.value === 'paused') {
        getSpeech().resume();
        phase.value = 'playing';

        if (pausedAt !== null) {
            startedAt += performance.now() - pausedAt;
            pausedAt = null;
        }

        if (source.value === 'estimate') {
            scheduleEstimate(session);
        } else if (source.value === 'pending') {
            startGraceTimer(session);
        }

        return;
    }

    getSpeech().pause();
    phase.value = 'paused';
    pausedAt = performance.now();
    clearTimers();
    avatar?.endSpeech();
}

/** Stop this reading; a reading that does not hold the slot does nothing else. */
function stop(): void {
    if (phase.value === 'idle') {
        return;
    }

    session += 1;
    clearTimers();

    if (isActiveSpeech(stop)) {
        getSpeech().stop();
        endActiveSpeech(stop);
    }

    avatar?.endSpeech();
    phase.value = 'idle';
    pausedAt = null;
    activeWord.value = null;
    source.value = 'idle';
}

// Each model is framed by hand, so switching the learner's style means rebuilding
// the scene. The stage itself is not rebuilt until it is next played.
watch(style, () => {
    avatar?.dispose();
    avatar = null;
    avatarState.value = 'idle';
    avatarError.value = '';
});

watch(
    () => props.text,
    () => {
        stop();
        notice.value = '';
    },
);

onMounted(() => {
    webgl.value = detectWebgl();
});

onBeforeUnmount(() => {
    unmounted = true;
    session += 1;
    clearTimers();

    if (isActiveSpeech(stop)) {
        getSpeech().stop();
        endActiveSpeech(stop);
    }

    avatar?.dispose();
    avatar = null;
});

defineExpose({ play, stop, playing });
</script>

<template>
    <div class="space-y-3">
        <div
            ref="stage"
            class="avatar-stage mx-auto w-full max-w-64 overflow-hidden rounded-lg bg-neutral-900"
            :class="asset.framing.stageAspect"
        >
            <div
                v-if="avatarState !== 'ready'"
                class="grid h-full place-items-center p-4 text-center"
            >
                <p
                    class="text-xs leading-relaxed"
                    :class="
                        avatarState === 'error'
                            ? 'text-neutral-100'
                            : 'text-neutral-400'
                    "
                >
                    <template v-if="avatarState === 'loading'">
                        Loading the avatar… it is a few megabytes and loads
                        once.
                    </template>
                    <template v-else-if="avatarState === 'error'">
                        {{ avatarError }}
                    </template>
                    <template v-else>
                        The avatar loads when you press play.
                    </template>
                </p>
            </div>
        </div>

        <p :aria-label="props.label" class="text-base leading-loose sm:text-lg">
            <template v-for="(segment, index) in segments" :key="index">
                <span v-if="segment.wordIndex === null">{{
                    segment.text
                }}</span>
                <span
                    v-else
                    class="rounded-sm px-0.5 transition-colors"
                    :class="
                        activeWord === segment.wordIndex
                            ? 'bg-primary/20 text-foreground'
                            : 'text-foreground/90'
                    "
                    :aria-current="
                        activeWord === segment.wordIndex ? 'true' : undefined
                    "
                    >{{ segment.text }}</span
                >
            </template>
        </p>

        <SpeechUnavailableNote v-if="!available" :reason="reason" />

        <p
            v-else-if="notice !== ''"
            role="alert"
            class="text-xs text-destructive"
        >
            {{ notice }}
        </p>

        <div v-if="available" class="flex flex-wrap items-center gap-2">
            <template v-if="playing">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    data-narrator-control="pause"
                    :aria-label="
                        paused
                            ? `Resume reading ${props.label} aloud`
                            : `Pause reading ${props.label} aloud`
                    "
                    :title="paused ? 'Resume' : 'Pause'"
                    @click="togglePause"
                >
                    <PlayIcon v-if="paused" aria-hidden="true" />
                    <PauseIcon v-else aria-hidden="true" />
                </Button>

                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    data-narrator-control="stop"
                    :aria-label="`Stop reading ${props.label} aloud`"
                    title="Stop"
                    @click="stop"
                >
                    <SquareIcon aria-hidden="true" />
                </Button>
            </template>

            <Button
                v-else
                type="button"
                variant="outline"
                size="sm"
                data-narrator-control="play"
                :aria-label="`Have the avatar read ${props.label} aloud`"
                @click="play"
            >
                <Volume2Icon aria-hidden="true" />
                Read aloud
            </Button>

            <SpeechSpeedControl />
        </div>
    </div>
</template>
