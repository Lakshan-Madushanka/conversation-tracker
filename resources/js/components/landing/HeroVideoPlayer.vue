<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRightIcon, PlayIcon } from '@lucide/vue';
import PromoFilmPlayer from '@/components/landing/PromoFilmPlayer.vue';
import { Button } from '@/components/ui/button';
import { register } from '@/routes';
import type { HeroMediaMetadata } from '@/types';

defineProps<{
    heroMedia: HeroMediaMetadata;
}>();

const filmRef = ref<InstanceType<typeof PromoFilmPlayer> | null>(null);

function startFilm(): void {
    filmRef.value?.replayFilm();
}
</script>

<template>
    <section
        id="hero"
        aria-label="Promotional story and hero"
        class="relative w-full overflow-hidden bg-slate-950 pt-20 pb-12 text-white sm:pt-24 sm:pb-16 lg:pb-20"
    >
        <!-- Subtle ambient lighting behind hero & 3D film -->
        <div
            class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top,_rgba(99,102,241,0.22),_transparent_55%),radial-gradient(ellipse_at_bottom_right,_rgba(14,165,233,0.12),_transparent_50%)]"
            aria-hidden="true"
        />

        <div class="relative mx-auto max-w-6xl px-4 sm:px-6">
            <!-- Hero headline & message above the 3D film -->
            <div class="mx-auto max-w-3xl text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-indigo-300 uppercase sm:text-sm"
                >
                    Spoken English Companion
                </p>
                <h1
                    class="mt-2.5 text-3xl font-semibold tracking-tight text-balance text-white sm:text-4xl lg:text-5xl"
                >
                    Stop Learning English. Start Speaking English.
                </h1>
                <p
                    class="mx-auto mt-3.5 max-w-2xl text-sm leading-relaxed text-pretty text-slate-200 sm:text-base lg:text-lg"
                >
                    Practice. Improve. Speak with Confidence. Turn your existing
                    English knowledge into natural everyday conversation with
                    your personal AI speaking partner and structured practice
                    library.
                </p>

                <div
                    class="mt-6 flex flex-col justify-center gap-3 sm:flex-row sm:items-center"
                >
                    <Button
                        size="lg"
                        class="min-h-11 bg-white text-slate-950 hover:bg-slate-100"
                        as-child
                    >
                        <Link :href="register.url()">
                            Start Practising for Free
                            <ArrowRightIcon aria-hidden="true" />
                        </Link>
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="lg"
                        class="min-h-11 border-white/25 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                        @click="startFilm"
                    >
                        <PlayIcon aria-hidden="true" />
                        Watch 78s 3D Story
                    </Button>
                </div>
            </div>

            <!-- Embedded 3D Animated Promo Film directly below the hero text -->
            <div class="mt-8 sm:mt-10">
                <PromoFilmPlayer ref="filmRef" />
            </div>
        </div>
    </section>
</template>
