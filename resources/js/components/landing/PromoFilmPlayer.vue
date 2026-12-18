<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    ChevronDownIcon,
    ChevronUpIcon,
    Maximize2Icon,
    Minimize2Icon,
    PauseIcon,
    PlayIcon,
    RotateCcwIcon,
    SkipBackIcon,
    SkipForwardIcon,
    SquareIcon,
    SubtitlesIcon,
    Volume2Icon,
    VolumeXIcon,
} from '@lucide/vue';
import type { FilmEngine } from '@/lib/promo-film/FilmEngine';
import {
    FILM_DURATION,
    SCENE_CHAPTERS,
    formatTimecode,
    getCaptionAtTime,
    getSceneAtTime,
} from '@/lib/promo-film/story';

const stageRef = ref<HTMLElement | null>(null);
const canvasMountRef = ref<HTMLElement | null>(null);

const currentTime = ref(0);
const currentSceneId = ref(1);
const isPlaying = ref(false);
const captionsEnabled = ref(true);
const musicEnabled = ref(false);
const controlsCollapsed = ref(false);
const playbackSpeed = ref(1);
const isFullscreen = ref(false);
const contextLost = ref(false);
const webglUnavailable = ref(false);
const hasStarted = ref(false);

let engine: FilmEngine | null = null;
let fallbackTimer: number | null = null;
let lastFallbackMs = 0;
let unmounted = false;

const activeScene = computed(() => getSceneAtTime(currentTime.value));
const activeCaption = computed(() =>
    hasStarted.value ? getCaptionAtTime(currentTime.value) : null,
);
const progressPercent = computed(() =>
    Math.min(100, Math.max(0, (currentTime.value / FILM_DURATION) * 100)),
);

const showEndCard = computed(() => currentTime.value >= 71.2);
const showThoughtOverlay = computed(
    () => currentTime.value >= 24.4 && currentTime.value <= 27.9,
);

const speedOptions = [0.75, 1, 1.25];

function canUseWebGL(): boolean {
    if (typeof document === 'undefined') {
        return false;
    }

    try {
        const canvas = document.createElement('canvas');
        const gl =
            canvas.getContext('webgl2') ||
            canvas.getContext('webgl') ||
            canvas.getContext('experimental-webgl');

        return Boolean(gl);
    } catch {
        return false;
    }
}

function clearFallbackTicker(): void {
    if (fallbackTimer !== null) {
        window.clearInterval(fallbackTimer);
        fallbackTimer = null;
    }
}

function startFallbackTicker(): void {
    clearFallbackTicker();
    lastFallbackMs = performance.now();

    fallbackTimer = window.setInterval(() => {
        const now = performance.now();
        const elapsed = ((now - lastFallbackMs) / 1000) * playbackSpeed.value;
        lastFallbackMs = now;

        const next = currentTime.value + elapsed;

        if (next >= FILM_DURATION) {
            currentTime.value = FILM_DURATION;
            currentSceneId.value = 6;
            isPlaying.value = false;
            clearFallbackTicker();

            return;
        }

        currentTime.value = next;
        currentSceneId.value = getSceneAtTime(next).id;
    }, 100);
}

function play(): void {
    hasStarted.value = true;

    if (currentTime.value >= FILM_DURATION - 0.05) {
        currentTime.value = 0;
        currentSceneId.value = 1;
        engine?.seek(0);
    }

    isPlaying.value = true;

    if (engine) {
        engine.setPlaying(true);
    } else if (webglUnavailable.value) {
        startFallbackTicker();
    }
}

function pause(): void {
    isPlaying.value = false;
    engine?.setPlaying(false);
    clearFallbackTicker();
}

function togglePlay(): void {
    if (isPlaying.value) {
        pause();
    } else {
        play();
    }
}

function stop(): void {
    pause();
    hasStarted.value = false;
    currentTime.value = 0;
    currentSceneId.value = 1;
    engine?.seek(0);
    engine?.setPlaying(false);
}

function replayFilm(): void {
    hasStarted.value = true;
    currentTime.value = 0;
    currentSceneId.value = 1;

    if (engine) {
        engine.seek(0);
        engine.setPlaying(true);
    } else if (webglUnavailable.value) {
        startFallbackTicker();
    }

    isPlaying.value = true;
}

function onScrub(event: Event): void {
    const input = event.target as HTMLInputElement;
    const targetTime = Number(input.value);
    hasStarted.value = true;
    currentTime.value = targetTime;
    currentSceneId.value = getSceneAtTime(targetTime).id;
    engine?.seek(targetTime);
}

function jumpToScene(sceneStart: number): void {
    hasStarted.value = true;
    currentTime.value = sceneStart;
    currentSceneId.value = getSceneAtTime(sceneStart).id;
    engine?.seek(sceneStart);
}

function jumpPrevScene(): void {
    const idx = SCENE_CHAPTERS.findIndex((s) => s.id === currentSceneId.value);
    const prev = SCENE_CHAPTERS[Math.max(0, idx - 1)];
    jumpToScene(prev.start);
}

function jumpNextScene(): void {
    const idx = SCENE_CHAPTERS.findIndex((s) => s.id === currentSceneId.value);
    const next = SCENE_CHAPTERS[Math.min(SCENE_CHAPTERS.length - 1, idx + 1)];
    jumpToScene(next.start);
}

function toggleCaptions(): void {
    captionsEnabled.value = !captionsEnabled.value;
}

function toggleMusic(): void {
    musicEnabled.value = !musicEnabled.value;
    engine?.setMusicEnabled(musicEnabled.value);
}

function cycleSpeed(): void {
    const idx = speedOptions.indexOf(playbackSpeed.value);
    const next = speedOptions[(idx + 1) % speedOptions.length];
    playbackSpeed.value = next;
    engine?.setSpeed(next);
}

function toggleFullscreen(): void {
    const el = stageRef.value;

    if (!el) {
        return;
    }

    if (!document.fullscreenElement) {
        void el.requestFullscreen?.();
    } else {
        void document.exitFullscreen?.();
    }
}

function onFullscreenChange(): void {
    isFullscreen.value = Boolean(document.fullscreenElement);
}

function onKeyDown(e: KeyboardEvent): void {
    if (
        e.target instanceof HTMLInputElement ||
        e.target instanceof HTMLTextAreaElement ||
        e.target instanceof HTMLButtonElement ||
        e.target instanceof HTMLAnchorElement
    ) {
        return;
    }

    const activeEl = stageRef.value;

    if (!activeEl || !activeEl.contains(document.activeElement)) {
        return;
    }

    if (e.code === 'Space') {
        e.preventDefault();
        togglePlay();
    } else if (e.key === 'h' || e.key === 'H') {
        controlsCollapsed.value = !controlsCollapsed.value;
    } else if (e.key === 'c' || e.key === 'C') {
        toggleCaptions();
    } else if (e.key === 'm' || e.key === 'M') {
        toggleMusic();
    } else if (e.key === 'ArrowRight') {
        jumpToScene(Math.min(FILM_DURATION, currentTime.value + 5));
    } else if (e.key === 'ArrowLeft') {
        jumpToScene(Math.max(0, currentTime.value - 5));
    }
}

function speakerColorClass(speaker?: string): string {
    if (speaker === 'Elena') {
        return 'text-teal-300';
    }

    if (speaker === 'Arjun') {
        return 'text-amber-300';
    }

    if (speaker === 'Thought') {
        return 'text-amber-200 italic';
    }

    return 'text-stone-300';
}

defineExpose({ play, pause, stop, replayFilm });

onMounted(async () => {
    window.addEventListener('keydown', onKeyDown);
    document.addEventListener('fullscreenchange', onFullscreenChange);

    if (!canUseWebGL() || !canvasMountRef.value) {
        webglUnavailable.value = true;

        return;
    }

    const prefersReducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    try {
        const { FilmEngine: FilmEngineClass } =
            await import('@/lib/promo-film/FilmEngine');

        if (unmounted || !canvasMountRef.value) {
            return;
        }

        engine = new FilmEngineClass(canvasMountRef.value, {
            onTimeUpdate(time, sceneId) {
                currentTime.value = time;
                currentSceneId.value = sceneId;
            },
            onEnded() {
                isPlaying.value = false;
            },
            onContextLost(lost) {
                contextLost.value = lost;
            },
        });

        if (prefersReducedMotion) {
            engine.setPlaying(false);
            isPlaying.value = false;
            hasStarted.value = false;
        } else {
            isPlaying.value = true;
            hasStarted.value = true;
            engine.setPlaying(true);
        }
    } catch {
        webglUnavailable.value = true;
    }
});

onBeforeUnmount(() => {
    unmounted = true;
    clearFallbackTicker();
    window.removeEventListener('keydown', onKeyDown);
    document.removeEventListener('fullscreenchange', onFullscreenChange);
    engine?.dispose();
    engine = null;
});
</script>

<template>
    <div
        ref="stageRef"
        tabindex="0"
        aria-label="3D Animated Promotional Film: Spoken English Companion"
        class="relative mx-auto w-full max-w-5xl overflow-hidden rounded-2xl border border-white/15 bg-[#0b0d11] shadow-[0_24px_80px_rgba(0,0,0,0.6)] select-none focus-visible:ring-3 focus-visible:ring-ring/60 focus-visible:outline-none"
    >
        <!-- 16:9 Widescreen Cinema Frame -->
        <div class="relative aspect-video w-full overflow-hidden bg-[#10141d]">
            <!-- Isolated WebGL Mount Container -->
            <div
                ref="canvasMountRef"
                class="h-full w-full cursor-pointer"
                @click="togglePlay"
            />

            <!-- Non-WebGL Graceful Fallback Stage -->
            <div
                v-if="webglUnavailable"
                class="absolute inset-0 flex flex-col items-center justify-center bg-gradient-to-br from-[#0f141e] via-[#141b36] to-[#1b2652] p-6 text-center"
            >
                <p
                    class="text-xs font-semibold tracking-wider text-amber-300 uppercase"
                >
                    Scene {{ activeScene.id }} · {{ activeScene.title }}
                </p>
                <p
                    class="mt-2 max-w-lg text-lg font-semibold text-white sm:text-2xl"
                >
                    Stop Learning English. Start Speaking English.
                </p>
                <p class="mt-2 max-w-md text-xs text-slate-300 sm:text-sm">
                    3D WebGL preview is unavailable in this environment. You can
                    still play through the 6-scene story timeline and captions
                    below.
                </p>
            </div>

            <!-- Subtle Cinema Edge Vignette Scrim -->
            <div
                class="pointer-events-none absolute inset-0"
                style="
                    background: radial-gradient(
                        ellipse at center,
                        transparent 58%,
                        rgba(8, 10, 14, 0.45) 100%
                    );
                "
            />
            <div
                class="pointer-events-none absolute inset-x-0 top-0 h-20 bg-gradient-to-b from-black/55 to-transparent"
            />
            <div
                class="pointer-events-none absolute inset-x-0 bottom-0 h-40 bg-gradient-to-t from-black/80 via-black/30 to-transparent"
            />

            <!-- WebGL Context Fallback -->
            <div
                v-if="contextLost"
                class="absolute inset-0 flex flex-col items-center justify-center bg-[#0f141e] p-8 text-center"
            >
                <p class="text-xl font-semibold text-stone-100">
                    3D graphics context paused
                </p>
                <p class="mt-2 max-w-md text-sm text-stone-400">
                    Your browser paused hardware rendering. Refresh or click
                    replay once graphics restore.
                </p>
            </div>

            <!-- Minimal Top-Left Wordmark & Active Scene -->
            <div
                class="pointer-events-none absolute top-3 left-4 z-10 flex items-baseline gap-2.5 sm:top-4 sm:left-5"
            >
                <span
                    class="text-sm font-semibold tracking-tight whitespace-nowrap text-stone-100 sm:text-base"
                >
                    Spoken English Companion
                </span>
                <span
                    class="hidden text-xs whitespace-nowrap text-stone-300 sm:inline"
                >
                    Scene {{ activeScene.id }} · {{ activeScene.title }}
                </span>
            </div>

            <!-- Scene 2 Emotional Thought Overlay -->
            <transition
                enter-active-class="transition duration-500 ease-out"
                enter-from-class="opacity-0 translate-y-2"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition duration-300 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="showThoughtOverlay"
                    class="pointer-events-none absolute inset-x-0 top-[20%] z-10 flex justify-center px-6"
                >
                    <p
                        class="max-w-xl text-center text-base leading-snug font-medium text-balance text-amber-100 italic sm:text-xl"
                        style="text-shadow: 0 2px 18px rgba(0, 0, 0, 0.85)"
                    >
                        “I understand English, but why can’t I speak it
                        confidently?”
                    </p>
                </div>
            </transition>

            <!-- Scene 6 Promotional End Card -->
            <transition
                enter-active-class="transition duration-700 ease-out"
                enter-from-class="opacity-0 scale-[0.98]"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition duration-300 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="showEndCard"
                    class="absolute inset-0 z-20 flex flex-col items-center justify-center bg-black/60 px-6 text-center"
                >
                    <p
                        class="max-w-3xl text-2xl font-semibold tracking-tight text-balance text-stone-50 sm:text-4xl"
                    >
                        Stop Learning English. Start Speaking English.
                    </p>
                    <p
                        class="mt-3 text-base font-medium text-amber-300 sm:text-lg"
                    >
                        Practice. Improve. Speak with Confidence.
                    </p>
                    <p class="mt-3 text-xs text-stone-200 sm:text-sm">
                        <span class="font-semibold text-white">
                            Spoken English Companion
                        </span>
                        — Your Personal English Speaking Partner
                    </p>
                    <button
                        type="button"
                        class="mt-6 inline-flex items-center gap-2 rounded-lg bg-amber-400 px-5 py-2.5 text-sm font-semibold text-[#0b0d11] transition-transform duration-150 hover:scale-[1.03] hover:bg-amber-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-300"
                        @click="replayFilm"
                    >
                        <RotateCcwIcon class="size-4" aria-hidden="true" />
                        Replay Film
                    </button>
                </div>
            </transition>

            <!-- Synchronized Cinema Captions (below controls dock on desktop overlay; clean bar below video on mobile) -->
            <div
                v-if="captionsEnabled && activeCaption && !showEndCard"
                class="pointer-events-none inset-x-0 z-10 hidden justify-center px-4 transition-transform duration-200 sm:absolute sm:flex sm:px-6"
                :class="
                    controlsCollapsed ? 'sm:bottom-10' : 'sm:bottom-[104px]'
                "
                aria-live="polite"
            >
                <div
                    data-hero-caption
                    class="max-w-2xl rounded-md bg-[#0b0d11]/82 px-4 py-2 text-center backdrop-blur-xs"
                >
                    <p
                        class="text-xs leading-relaxed text-balance text-stone-50 sm:text-sm"
                        :class="{
                            'text-amber-100 italic': activeCaption.highlight,
                        }"
                    >
                        <span
                            v-if="
                                activeCaption.speaker &&
                                activeCaption.speaker !== 'Narrator'
                            "
                            class="mr-1.5 font-semibold"
                            :class="speakerColorClass(activeCaption.speaker)"
                        >
                            {{
                                activeCaption.speaker === 'Thought'
                                    ? 'Arjun’s thought:'
                                    : `${activeCaption.speaker}:`
                            }}
                        </span>
                        {{ activeCaption.text }}
                    </p>
                </div>
            </div>

            <!-- Unified Collapsible Bottom Cinema Dock (desktop overlay) -->
            <div
                class="absolute inset-x-0 bottom-0 z-30 hidden flex-col items-center px-3 pb-3 transition-transform duration-300 ease-out sm:flex"
                :class="
                    controlsCollapsed
                        ? 'translate-y-[calc(100%-30px)]'
                        : 'translate-y-0'
                "
            >
                <button
                    type="button"
                    class="mb-1 inline-flex items-center gap-1 rounded-t-md border border-b-0 border-white/12 bg-[#0d1016]/88 px-2.5 py-0.5 text-[11px] font-medium whitespace-nowrap text-stone-300 transition-colors hover:text-white focus-visible:outline-2 focus-visible:outline-amber-300"
                    :aria-expanded="!controlsCollapsed"
                    @click="controlsCollapsed = !controlsCollapsed"
                >
                    <ChevronDownIcon
                        v-if="!controlsCollapsed"
                        class="size-3.5"
                        aria-hidden="true"
                    />
                    <ChevronUpIcon v-else class="size-3.5" aria-hidden="true" />
                    {{ controlsCollapsed ? 'Show Controls' : 'Hide Controls' }}
                </button>

                <div
                    class="w-full max-w-[960px] rounded-xl border border-white/12 bg-[#0d1016]/92 px-3 py-2 text-stone-100 shadow-[0_14px_40px_rgba(0,0,0,0.65)] sm:px-4 sm:py-2.5"
                >
                    <!-- Interactive Timeline Scrubber with 6 Scene Markers -->
                    <div class="relative mb-2 pt-1">
                        <div
                            class="relative h-1 w-full rounded-full bg-white/18"
                        >
                            <div
                                class="h-full rounded-full bg-amber-400"
                                :style="{ width: `${progressPercent}%` }"
                            />
                            <span
                                v-for="ch in SCENE_CHAPTERS.slice(1)"
                                :key="ch.id"
                                class="pointer-events-none absolute top-[-2px] h-2 w-[2px] -translate-x-1/2 bg-[#0b0d11]/90"
                                :style="{
                                    left: `${(ch.start / FILM_DURATION) * 100}%`,
                                }"
                                :title="ch.title"
                            />
                        </div>
                        <input
                            type="range"
                            min="0"
                            :max="FILM_DURATION"
                            step="0.1"
                            :value="currentTime"
                            aria-label="Film timeline scrubber"
                            class="cinema-scrubber absolute inset-x-0 top-[-4px] h-4 w-full"
                            @input="onScrub"
                        />
                    </div>

                    <!-- Transport & Scene Controls Row -->
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <!-- Left: Transport + Timecode -->
                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                class="flex size-8 items-center justify-center rounded-md text-stone-300 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-amber-300"
                                aria-label="Previous scene"
                                @click="jumpPrevScene"
                            >
                                <SkipBackIcon
                                    class="size-4"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                data-hero-play
                                class="flex size-8 items-center justify-center rounded-lg bg-amber-400 text-[#0b0d11] transition-colors hover:bg-amber-300 focus-visible:outline-2 focus-visible:outline-amber-300 sm:size-9"
                                :aria-label="
                                    isPlaying ? 'Pause film' : 'Play film'
                                "
                                @click="togglePlay"
                            >
                                <PauseIcon
                                    v-if="isPlaying"
                                    class="size-4 fill-current"
                                    aria-hidden="true"
                                />
                                <PlayIcon
                                    v-else
                                    class="ml-0.5 size-4 fill-current"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                data-hero-stop
                                class="flex size-8 items-center justify-center rounded-md text-stone-300 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-amber-300"
                                aria-label="Stop film"
                                @click="stop"
                            >
                                <SquareIcon
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                class="flex size-8 items-center justify-center rounded-md text-stone-300 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-amber-300"
                                aria-label="Next scene"
                                @click="jumpNextScene"
                            >
                                <SkipForwardIcon
                                    class="size-4"
                                    aria-hidden="true"
                                />
                            </button>
                            <button
                                type="button"
                                data-hero-restart
                                class="flex size-8 items-center justify-center rounded-md text-stone-300 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-amber-300"
                                aria-label="Restart film"
                                @click="replayFilm"
                            >
                                <RotateCcwIcon
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                            </button>

                            <span
                                class="ml-1 font-mono text-[11px] whitespace-nowrap text-stone-300 tabular-nums sm:text-xs"
                            >
                                {{ formatTimecode(currentTime) }} /
                                {{ formatTimecode(FILM_DURATION) }}
                            </span>
                        </div>

                        <!-- Center: Compact Scene Jump Tabs -->
                        <nav
                            class="hidden items-center gap-0.5 rounded-lg bg-white/6 p-0.5 lg:flex"
                            aria-label="Scene chapters"
                        >
                            <button
                                v-for="ch in SCENE_CHAPTERS"
                                :key="ch.id"
                                type="button"
                                class="shrink-0 rounded-md px-2 py-1 text-xs font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-amber-300"
                                :class="
                                    currentSceneId === ch.id
                                        ? 'bg-white/16 text-amber-300'
                                        : 'text-stone-400 hover:text-stone-100'
                                "
                                @click="jumpToScene(ch.start)"
                            >
                                {{ ch.id }}. {{ ch.shortTitle }}
                            </button>
                        </nav>

                        <!-- Right: Captions, Music, Speed, Fullscreen -->
                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                data-hero-captions
                                class="inline-flex h-8 shrink-0 items-center gap-1 rounded-md px-2 text-xs font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-amber-300"
                                :class="
                                    captionsEnabled
                                        ? 'bg-white/14 text-amber-300'
                                        : 'text-stone-400 hover:bg-white/8 hover:text-stone-100'
                                "
                                :aria-pressed="captionsEnabled"
                                :aria-label="
                                    captionsEnabled
                                        ? 'Disable captions'
                                        : 'Enable captions'
                                "
                                @click="toggleCaptions"
                            >
                                <SubtitlesIcon
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                CC
                            </button>

                            <button
                                type="button"
                                data-hero-mute
                                class="inline-flex h-8 shrink-0 items-center gap-1 rounded-md px-2 text-xs font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-amber-300"
                                :class="
                                    musicEnabled
                                        ? 'bg-white/14 text-amber-300'
                                        : 'text-stone-300 hover:bg-white/8 hover:text-white'
                                "
                                :aria-pressed="musicEnabled"
                                :aria-label="
                                    musicEnabled ? 'Mute music' : 'Play music'
                                "
                                @click="toggleMusic"
                            >
                                <Volume2Icon
                                    v-if="musicEnabled"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <VolumeXIcon
                                    v-else
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <span class="hidden sm:inline">
                                    {{ musicEnabled ? 'Music On' : 'Music' }}
                                </span>
                            </button>

                            <button
                                type="button"
                                class="h-8 shrink-0 rounded-md px-2 font-mono text-xs whitespace-nowrap text-stone-300 tabular-nums transition-colors hover:bg-white/8 hover:text-white focus-visible:outline-2 focus-visible:outline-amber-300"
                                aria-label="Playback speed"
                                @click="cycleSpeed"
                            >
                                {{ playbackSpeed }}×
                            </button>

                            <button
                                type="button"
                                class="flex size-8 items-center justify-center rounded-md text-stone-300 transition-colors hover:bg-white/8 hover:text-white focus-visible:outline-2 focus-visible:outline-amber-300"
                                :aria-label="
                                    isFullscreen
                                        ? 'Exit fullscreen'
                                        : 'Enter fullscreen'
                                "
                                @click="toggleFullscreen"
                            >
                                <Minimize2Icon
                                    v-if="isFullscreen"
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                <Maximize2Icon
                                    v-else
                                    class="size-4"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mobile-only Captions & Controls stacked cleanly below the 16:9 canvas so the 3D scene stays unobstructed -->
        <div
            class="border-t border-white/10 bg-[#0d1016] px-3 py-2.5 text-stone-100 sm:hidden"
        >
            <div
                v-if="captionsEnabled && activeCaption && !showEndCard"
                data-hero-caption-mobile
                class="mb-2.5 rounded-md bg-white/6 px-3 py-2 text-center"
                aria-live="polite"
            >
                <p
                    class="text-xs leading-relaxed text-balance text-stone-50"
                    :class="{
                        'text-amber-100 italic': activeCaption.highlight,
                    }"
                >
                    <span
                        v-if="
                            activeCaption.speaker &&
                            activeCaption.speaker !== 'Narrator'
                        "
                        class="mr-1 font-semibold"
                        :class="speakerColorClass(activeCaption.speaker)"
                    >
                        {{
                            activeCaption.speaker === 'Thought'
                                ? 'Arjun’s thought:'
                                : `${activeCaption.speaker}:`
                        }}
                    </span>
                    {{ activeCaption.text }}
                </p>
            </div>

            <div class="relative mb-2 pt-1">
                <div class="relative h-1 w-full rounded-full bg-white/18">
                    <div
                        class="h-full rounded-full bg-amber-400"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>
                <input
                    type="range"
                    min="0"
                    :max="FILM_DURATION"
                    step="0.1"
                    :value="currentTime"
                    aria-label="Mobile film timeline scrubber"
                    class="cinema-scrubber absolute inset-x-0 top-[-4px] h-4 w-full"
                    @input="onScrub"
                />
            </div>

            <div class="flex items-center justify-between gap-1">
                <div class="flex items-center gap-0.5">
                    <button
                        type="button"
                        class="flex size-9 items-center justify-center rounded-md text-stone-300 hover:bg-white/10 hover:text-white"
                        aria-label="Previous scene"
                        @click="jumpPrevScene"
                    >
                        <SkipBackIcon class="size-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="flex size-9 items-center justify-center rounded-lg bg-amber-400 text-[#0b0d11] hover:bg-amber-300"
                        :aria-label="isPlaying ? 'Pause film' : 'Play film'"
                        @click="togglePlay"
                    >
                        <PauseIcon
                            v-if="isPlaying"
                            class="size-4 fill-current"
                            aria-hidden="true"
                        />
                        <PlayIcon
                            v-else
                            class="ml-0.5 size-4 fill-current"
                            aria-hidden="true"
                        />
                    </button>
                    <button
                        type="button"
                        class="flex size-9 items-center justify-center rounded-md text-stone-300 hover:bg-white/10 hover:text-white"
                        aria-label="Stop film"
                        @click="stop"
                    >
                        <SquareIcon class="size-3.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="flex size-9 items-center justify-center rounded-md text-stone-300 hover:bg-white/10 hover:text-white"
                        aria-label="Next scene"
                        @click="jumpNextScene"
                    >
                        <SkipForwardIcon class="size-4" aria-hidden="true" />
                    </button>
                </div>

                <span
                    class="font-mono text-[11px] whitespace-nowrap text-stone-300 tabular-nums"
                >
                    {{ formatTimecode(currentTime) }} /
                    {{ formatTimecode(FILM_DURATION) }}
                </span>

                <div class="flex items-center gap-0.5">
                    <button
                        type="button"
                        class="inline-flex h-9 items-center gap-1 rounded-md px-2 text-xs font-medium"
                        :class="
                            captionsEnabled
                                ? 'bg-white/14 text-amber-300'
                                : 'text-stone-400 hover:bg-white/8 hover:text-stone-100'
                        "
                        :aria-pressed="captionsEnabled"
                        aria-label="Toggle captions"
                        @click="toggleCaptions"
                    >
                        <SubtitlesIcon class="size-3.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-9 items-center gap-1 rounded-md px-2 text-xs font-medium"
                        :class="
                            musicEnabled
                                ? 'bg-white/14 text-amber-300'
                                : 'text-stone-300 hover:bg-white/8 hover:text-white'
                        "
                        :aria-pressed="musicEnabled"
                        aria-label="Toggle music"
                        @click="toggleMusic"
                    >
                        <Volume2Icon
                            v-if="musicEnabled"
                            class="size-3.5"
                            aria-hidden="true"
                        />
                        <VolumeXIcon
                            v-else
                            class="size-3.5"
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
