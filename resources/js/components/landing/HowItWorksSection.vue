<script setup lang="ts">
import { HOW_IT_WORKS_STEPS } from '@/data/landing';
</script>

<template>
    <section
        id="how-it-works"
        aria-labelledby="how-it-works-heading"
        class="border-b border-border/60 bg-muted/25 py-16 sm:py-24"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-primary uppercase sm:text-sm"
                >
                    Simple Daily Routine
                </p>
                <h2
                    id="how-it-works-heading"
                    class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl lg:text-4xl"
                >
                    Four Simple Steps From Hesitation to Confidence
                </h2>
                <p
                    class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                >
                    Built to fit into a busy day—even five minutes of focused
                    practice builds momentum.
                </p>
            </div>

            <ol class="relative mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                <li
                    v-for="item in HOW_IT_WORKS_STEPS"
                    :key="item.step"
                    class="relative flex flex-col justify-between rounded-2xl border border-border bg-card p-6"
                >
                    <div>
                        <div class="flex items-center justify-between">
                            <span
                                class="inline-flex size-10 items-center justify-center rounded-xl bg-primary/10 text-sm font-bold text-primary tabular-nums"
                            >
                                {{ item.step }}
                            </span>
                            <span
                                v-if="item.step !== '04'"
                                class="ml-3 hidden h-px flex-1 bg-border lg:block"
                                aria-hidden="true"
                            />
                        </div>

                        <h3 class="mt-4 text-lg font-semibold text-foreground">
                            {{ item.title }}
                        </h3>
                        <p
                            class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ item.description }}
                        </p>
                    </div>

                    <p
                        class="mt-4 rounded-lg bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
                    >
                        {{ item.detail }}
                    </p>
                </li>
            </ol>
        </div>
    </section>
</template>
