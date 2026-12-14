<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { CopyIcon, PauseIcon, PlayIcon, SquareIcon } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useSpeechAvailability } from '@/composables/useSpeechAvailability';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    avatarAssetFor,
    avatarStyles,
    createAvatar,
    type AvatarHandle,
    type AvatarStyle,
} from '@/lib/avatar';
import {
    beginActiveSpeech,
    endActiveSpeech,
    estimateWordSchedule,
    getSpeech,
    isActiveSpeech,
    SPEECH_RATES,
    speechRateLabel,
    wordAtOffset,
    wordIndexAt,
    wordRanges,
    type WordHighlightSource,
    type WordRange,
    type WordTiming,
} from '@/lib/speech';

defineOptions({ layout: AppLayout });

/** A short delay before the estimate takes over from a silent boundary API. */
const BOUNDARY_GRACE_MS = 600;

const SENTENCES = [
    'The quick brown fox jumps over the lazy dog.',
    'Would you like to practice ordering a coffee, or shall we talk about your weekend plans?',
    "I've been learning English for three years, and I still find some sounds difficult.",
];

interface PrototypeRun {
    sentence: string;
    avatarStyle: AvatarStyle;
    voice: string;
    rate: number;
    boundariesAdvertised: boolean;
    firstBoundaryMs: number | null;
    lateBoundaries: number;
    highlightSource: 'boundary' | 'estimate' | 'none';
    result: 'completed' | 'error' | 'stopped';
    at: string;
}

interface Segment {
    text: string;
    wordIndex: number | null;
}

type Phase = 'idle' | 'playing' | 'paused';
type AvatarState = 'idle' | 'loading' | 'ready' | 'error';

const { available, boundaries, reason, supported, voice } =
    useSpeechAvailability();

const stage = ref<HTMLElement | null>(null);
const chosen = ref(0);
const style = ref<AvatarStyle>('human');
const rate = ref(1);
const phase = ref<Phase>('idle');
const source = ref<'idle' | WordHighlightSource>('idle');
const activeWord = ref<number | null>(null);
const schedule = ref<WordTiming[]>([]);
const status = ref('Press Play to load the avatar and speak the sentence.');
const message = ref('');
const boundariesObserved = ref<number | null>(null);
const lateBoundaries = ref(0);
const runs = ref<PrototypeRun[]>([]);
const copyNote = ref('');
const webgl = ref<boolean | null>(null);
const avatarState = ref<AvatarState>('idle');
const avatarError = ref('');

const styleOptions = avatarStyles.map((value) => ({
    value,
    label: avatarAssetFor(value).label,
}));

const sentence = computed(() => SENTENCES[chosen.value] ?? SENTENCES[0]!);
const asset = computed(() => avatarAssetFor(style.value));
const playing = computed(() => phase.value !== 'idle');
const paused = computed(() => phase.value === 'paused');

const segments = computed<Segment[]>(() => {
    const text = sentence.value;
    const words = wordRanges(text);
    const parts: Segment[] = [];

    let cursor = 0;

    words.forEach((word, index) => {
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
    });

    if (cursor < text.length) {
        parts.push({ text: text.slice(cursor), wordIndex: null });
    }

    return parts;
});

const voiceLabel = computed(() => {
    const current = voice.value;

    if (current === null) {
        return 'No English voice is installed on this device.';
    }

    return `${current.name} (${current.lang}${current.local ? ', on this device' : ', network voice'})`;
});

const sourceLabel = computed(() => {
    switch (source.value) {
        case 'pending':
            return 'Waiting for boundaries';
        case 'boundary':
            return 'Browser boundaries';
        case 'estimate':
            return 'Estimated timing';
        default:
            return 'Not started';
    }
});

const sourceVariant = computed(
    (): 'default' | 'secondary' | 'outline' | 'ghost' => {
        switch (source.value) {
            case 'boundary':
                return 'secondary';
            case 'estimate':
                return 'outline';
            case 'pending':
                return 'default';
            default:
                return 'ghost';
        }
    },
);

const sourceExplanation = computed(() => {
    switch (source.value) {
        case 'pending':
            return `The browser promised word boundaries. If none arrives within ${BOUNDARY_GRACE_MS} ms, the estimate takes over.`;
        case 'boundary':
            return 'The browser is reporting word boundaries, so the highlight follows the voice.';
        case 'estimate':
            return 'The browser is not reporting usable word boundaries, so the highlight follows the estimated timing.';
        default:
            return 'Press Play to compare the browser’s word boundaries with the estimate.';
    }
});

const avatarLabel = computed(() => {
    switch (avatarState.value) {
        case 'loading':
            return 'Loading';
        case 'ready':
            return 'Ready';
        case 'error':
            return 'Unavailable';
        default:
            return 'Not loaded';
    }
});

const capabilities = computed(() => [
    {
        label: 'Speech synthesis',
        value: supported.value ? 'Available' : 'Unavailable',
        ok: supported.value,
    },
    {
        label: 'English voice',
        value:
            voice.value === null
                ? 'None found'
                : `${voice.value.name} (${voice.value.lang})`,
        ok: voice.value !== null,
    },
    {
        label: 'Boundaries advertised',
        value: boundaries.value ? 'Yes' : 'No',
        ok: boundaries.value,
    },
    {
        label: 'First boundary observed',
        value:
            boundariesObserved.value === null
                ? 'Not yet'
                : `${boundariesObserved.value} ms`,
        ok: boundariesObserved.value !== null,
    },
    {
        label: 'Late boundaries ignored',
        value: String(lateBoundaries.value),
        ok: lateBoundaries.value === 0,
    },
    {
        label: 'WebGL',
        value:
            webgl.value === null
                ? 'Checking…'
                : webgl.value
                  ? 'Available'
                  : 'Unavailable',
        ok: webgl.value === true,
    },
    {
        label: 'Avatar',
        value: `${asset.value.label} · ${avatarLabel.value}`,
        ok: avatarState.value === 'ready',
    },
    {
        label: 'Avatar licence',
        value: `${asset.value.licence} · ${asset.value.name}`,
        ok: true,
    },
]);

const reportText = computed(() =>
    JSON.stringify(
        {
            browser:
                typeof navigator === 'undefined'
                    ? 'server'
                    : navigator.userAgent,
            speechSupported: supported.value,
            voice:
                voice.value === null
                    ? null
                    : {
                          name: voice.value.name,
                          lang: voice.value.lang,
                          local: voice.value.local,
                      },
            boundariesAdvertised: boundaries.value,
            firstBoundaryMs: boundariesObserved.value,
            webgl: webgl.value,
            avatar: {
                style: asset.value.style,
                name: asset.value.name,
                licence: asset.value.licence,
                source: asset.value.source,
                framing: asset.value.framing.cameraView,
                state: avatarState.value,
                error: avatarError.value || null,
            },
            runs: runs.value,
        },
        null,
        2,
    ),
);

let avatar: AvatarHandle | null = null;
let session = 0;
let startedAt = 0;
let pausedAt: number | null = null;
let graceTimer: number | null = null;
let estimateTimer: number | null = null;
let words: WordRange[] = [];
let hasRun = false;
let runSentence = '';
let runStyle: AvatarStyle = 'human';
let runVoice = '';
let runRate = 1;
let runAdvertised = false;
let runAt = '';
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

function finishRun(result: PrototypeRun['result']): void {
    if (!hasRun) {
        return;
    }

    runs.value.unshift({
        sentence: runSentence,
        avatarStyle: runStyle,
        voice: runVoice,
        rate: runRate,
        boundariesAdvertised: runAdvertised,
        firstBoundaryMs: boundariesObserved.value,
        lateBoundaries: lateBoundaries.value,
        highlightSource:
            source.value === 'boundary'
                ? 'boundary'
                : source.value === 'estimate'
                  ? 'estimate'
                  : 'none',
        result,
        at: runAt,
    });

    hasRun = false;
}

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
        sentence.value.slice(word.start, word.end),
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

function beginEstimate(): void {
    if (phase.value !== 'playing') {
        return;
    }

    source.value = 'estimate';
    status.value = 'Speaking with estimated word timing.';
    scheduleEstimate(session);
}

function startGraceTimer(token: number): void {
    if (graceTimer !== null) {
        window.clearTimeout(graceTimer);
    }

    graceTimer = window.setTimeout(() => {
        graceTimer = null;

        if (token === session && source.value === 'pending') {
            beginEstimate();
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
            'This browser cannot draw the 3D avatar. The sentence and word highlighting still work.';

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

        if (unmounted) {
            created.dispose();

            return;
        }

        if (phase.value === 'idle') {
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
            'The 3D avatar could not load on this device. The sentence and word highlighting still work.';
    }
}

function play(): void {
    if (!available.value) {
        message.value = reason.value;

        return;
    }

    if (phase.value !== 'idle') {
        stop();
    }

    message.value = '';
    copyNote.value = '';
    words = wordRanges(sentence.value);
    schedule.value = estimateWordSchedule(sentence.value, rate.value);
    activeWord.value = null;
    boundariesObserved.value = null;
    lateBoundaries.value = 0;
    source.value = boundaries.value ? 'pending' : 'estimate';
    phase.value = 'playing';
    pausedAt = null;
    hasRun = true;
    runSentence = sentence.value;
    runStyle = style.value;
    runVoice = voiceLabel.value;
    runRate = rate.value;
    runAdvertised = boundaries.value;
    runAt = new Date().toISOString();
    session += 1;
    const token = session;
    startedAt = performance.now();
    beginActiveSpeech(stop);
    status.value = 'Starting the voice.';

    void ensureAvatar();

    getSpeech().speak(
        {
            text: sentence.value,
            voice: voice.value,
            rate: rate.value,
        },
        {
            onStart: (): void => {
                if (token !== session) {
                    return;
                }

                startedAt = performance.now();
                avatar?.beginSpeech();
                status.value = 'Speaking.';

                if (!boundaries.value) {
                    source.value = 'estimate';
                    scheduleEstimate(token);

                    return;
                }

                startGraceTimer(token);
            },
            onBoundary: (boundary): void => {
                if (token !== session) {
                    return;
                }

                const delay = Math.round(performance.now() - startedAt);

                if (boundariesObserved.value === null) {
                    boundariesObserved.value = delay;
                }

                if (source.value === 'estimate') {
                    lateBoundaries.value += 1;

                    return;
                }

                if (graceTimer !== null) {
                    window.clearTimeout(graceTimer);
                    graceTimer = null;
                }

                source.value = 'boundary';
                status.value = 'Following the browser’s word boundaries.';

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

                clearTimers();
                endActiveSpeech(stop);
                avatar?.endSpeech();
                finishRun('completed');
                phase.value = 'idle';
                pausedAt = null;
                activeWord.value = null;
                source.value = 'idle';
                status.value = 'Finished.';
            },
            onError: (text): void => {
                if (token !== session) {
                    return;
                }

                message.value = text;
                clearTimers();
                endActiveSpeech(stop);
                avatar?.endSpeech();
                finishRun('error');
                phase.value = 'idle';
                pausedAt = null;
                activeWord.value = null;
                source.value = 'idle';
                status.value = 'The voice could not finish.';
            },
        },
    );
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

        status.value = 'Speaking.';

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
    status.value = 'Paused.';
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
    finishRun('stopped');
    phase.value = 'idle';
    pausedAt = null;
    activeWord.value = null;
    source.value = 'idle';
    status.value = 'Stopped.';
}

async function copyReport(): Promise<void> {
    try {
        await navigator.clipboard.writeText(reportText.value);
        copyNote.value = 'Report copied.';
    } catch {
        copyNote.value =
            'Copy was blocked. Select the report text and copy it manually.';
    }
}

/** Each model is framed by hand, so switching styles means rebuilding the scene. */
function reloadAvatar(): void {
    avatar?.dispose();
    avatar = null;
    avatarState.value = 'idle';
    avatarError.value = '';

    if (phase.value !== 'idle') {
        void ensureAvatar();
    }
}

watch(style, reloadAvatar);

watch(chosen, () => {
    if (phase.value !== 'idle') {
        stop();
    }

    activeWord.value = null;
    message.value = '';
});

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
</script>

<template>
    <Head title="Avatar prototype" />

    <div class="mx-auto w-full max-w-5xl px-4 py-6 sm:px-6">
        <PageHeader
            title="Avatar prototype"
            description="Local spike for Premium AI Mode: a 3D avatar mouths a fixed sentence while the browser speaks it."
        />

        <div class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <div class="space-y-4">
                <Card class="overflow-hidden">
                    <CardContent class="p-0">
                        <div
                            ref="stage"
                            class="avatar-stage relative w-full overflow-hidden bg-neutral-900"
                            :class="asset.framing.stageAspect"
                        >
                            <div
                                v-if="avatarState !== 'ready'"
                                class="pointer-events-none absolute inset-0 grid place-items-center p-6 text-center"
                            >
                                <div class="space-y-2">
                                    <p
                                        class="text-sm font-medium text-neutral-100"
                                    >
                                        <template
                                            v-if="avatarState === 'loading'"
                                        >
                                            Loading the avatar…
                                        </template>
                                        <template
                                            v-else-if="avatarState === 'error'"
                                        >
                                            {{ avatarError }}
                                        </template>
                                        <template v-else>
                                            The avatar loads when you press
                                            Play.
                                        </template>
                                    </p>
                                    <p
                                        v-if="avatarState === 'loading'"
                                        class="text-xs text-neutral-400"
                                    >
                                        The 3D model is a few megabytes. It is
                                        loaded once and only on this screen.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="border-t p-4 sm:p-5">
                            <p
                                class="text-lg leading-loose sm:text-xl"
                                aria-label="Sentence"
                            >
                                <template
                                    v-for="(segment, index) in segments"
                                    :key="index"
                                >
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
                                            activeWord === segment.wordIndex
                                                ? 'true'
                                                : undefined
                                        "
                                        >{{ segment.text }}</span
                                    >
                                </template>
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base">Controls</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="space-y-2">
                            <span
                                id="prototype-style"
                                class="text-sm font-medium"
                            >
                                Avatar
                            </span>
                            <div
                                class="flex flex-wrap items-center gap-2"
                                role="group"
                                aria-labelledby="prototype-style"
                            >
                                <Button
                                    v-for="option in styleOptions"
                                    :key="option.value"
                                    type="button"
                                    size="sm"
                                    :variant="
                                        style === option.value
                                            ? 'default'
                                            : 'outline'
                                    "
                                    :aria-pressed="style === option.value"
                                    @click="style = option.value"
                                >
                                    {{ option.label }}
                                </Button>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <label
                                for="prototype-sentence"
                                class="text-sm font-medium"
                            >
                                Sentence
                            </label>
                            <select
                                id="prototype-sentence"
                                v-model.number="chosen"
                                class="h-9 w-full rounded-lg border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 dark:bg-input/30"
                            >
                                <option
                                    v-for="(option, index) in SENTENCES"
                                    :key="option"
                                    :value="index"
                                >
                                    {{ option }}
                                </option>
                            </select>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <Button type="button" @click="play">
                                <PlayIcon aria-hidden="true" />
                                {{ playing ? 'Restart' : 'Play' }}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="!playing"
                                @click="togglePause"
                            >
                                <PlayIcon v-if="paused" aria-hidden="true" />
                                <PauseIcon v-else aria-hidden="true" />
                                {{ paused ? 'Resume' : 'Pause' }}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="!playing"
                                @click="stop"
                            >
                                <SquareIcon aria-hidden="true" />
                                Stop
                            </Button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm text-muted-foreground">
                                Speed
                            </span>
                            <Button
                                v-for="option in SPEECH_RATES"
                                :key="option"
                                type="button"
                                size="sm"
                                :variant="
                                    rate === option ? 'default' : 'outline'
                                "
                                :disabled="playing"
                                @click="rate = option"
                            >
                                {{ speechRateLabel(option) }}
                            </Button>
                        </div>

                        <p class="text-sm text-muted-foreground">
                            {{ voiceLabel }}
                        </p>

                        <p class="text-sm" role="status" aria-live="polite">
                            {{ status }}
                        </p>
                        <p
                            v-if="message"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ message }}
                        </p>
                    </CardContent>
                </Card>
            </div>

            <div class="space-y-4">
                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base">
                            Word highlight
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-muted-foreground">
                                Driven by
                            </span>
                            <Badge :variant="sourceVariant">
                                {{ sourceLabel }}
                            </Badge>
                        </div>
                        <p class="text-muted-foreground">
                            {{ sourceExplanation }}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base">Capabilities</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="space-y-2 text-sm">
                            <div
                                v-for="capability in capabilities"
                                :key="capability.label"
                                class="flex items-start justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">
                                    {{ capability.label }}
                                </dt>
                                <dd
                                    class="text-right"
                                    :class="
                                        capability.ok
                                            ? 'text-foreground'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ capability.value }}
                                </dd>
                            </div>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base">Report</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <p class="text-sm text-muted-foreground">
                            Try different browsers and voices, then copy this
                            report into the pull request.
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="copyReport"
                        >
                            <CopyIcon aria-hidden="true" />
                            Copy report
                        </Button>
                        <p
                            v-if="copyNote"
                            class="text-sm text-muted-foreground"
                            role="status"
                        >
                            {{ copyNote }}
                        </p>
                        <pre
                            class="max-h-64 overflow-auto rounded-lg bg-muted p-3 text-xs whitespace-pre-wrap"
                            >{{ reportText }}</pre>
                    </CardContent>
                </Card>

                <p class="text-xs text-muted-foreground">
                    {{ asset.note }}
                    <a
                        :href="asset.source"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline underline-offset-2"
                        >{{ asset.name }}</a
                    >
                    (
                    <a
                        :href="asset.licenceUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline underline-offset-2"
                        >{{ asset.licence }}</a
                    >). Audio never leaves this browser; only the device voice
                    is used.
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped>
.avatar-stage :deep(canvas) {
    display: block;
    width: 100%;
    height: 100%;
}
</style>
