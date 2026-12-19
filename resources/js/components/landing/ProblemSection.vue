<script setup lang="ts">
import { MessageSquareOffIcon, SparklesIcon } from '@lucide/vue';
import { PROBLEM_POINTS } from '@/data/landing';
</script>

<template>
    <section
        id="problem"
        aria-labelledby="problem-heading"
        class="border-b border-border/60 bg-background py-16 sm:py-24"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-primary uppercase sm:text-sm"
                >
                    Sound familiar?
                </p>
                <h2
                    id="problem-heading"
                    class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl lg:text-4xl"
                >
                    You Know English. But Can You Actually Speak It?
                </h2>
                <p
                    class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                >
                    Most learners do not lack effort or grammar knowledge. The
                    gap appears the moment a real conversation starts.
                </p>
            </div>

            <div
                class="mt-10 grid gap-4 sm:grid-cols-2 lg:mt-14 lg:grid-cols-3"
            >
                <article
                    v-for="point in PROBLEM_POINTS"
                    :key="point.title"
                    class="flex flex-col justify-between rounded-xl border border-border bg-card p-5 transition-colors hover:border-primary/35"
                >
                    <div>
                        <div
                            class="mb-3 inline-flex size-9 items-center justify-center rounded-lg bg-muted text-muted-foreground"
                            aria-hidden="true"
                        >
                            <MessageSquareOffIcon class="size-4" />
                        </div>
                        <h3 class="text-base font-semibold text-foreground">
                            {{ point.title }}
                        </h3>
                        <p
                            class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ point.description }}
                        </p>
                    </div>

                    <p
                        class="mt-4 rounded-lg bg-muted/60 px-3 py-2 text-xs text-muted-foreground italic"
                    >
                        {{ point.innerThought }}
                    </p>
                </article>
            </div>

            <!-- Calm transition callout into the solution -->
            <div
                class="mx-auto mt-12 max-w-3xl rounded-2xl border border-primary/20 bg-primary/5 px-6 py-6 text-center sm:px-8"
            >
                <p
                    class="inline-flex items-center gap-1.5 text-xs font-semibold tracking-wider text-primary uppercase"
                >
                    <SparklesIcon class="size-3.5" aria-hidden="true" />
                    The turning point
                </p>
                <p
                    class="mt-2 text-lg font-semibold tracking-tight text-balance text-foreground sm:text-xl"
                >
                    The problem isn’t that you don’t know English. You need more
                    opportunities to speak it.
                </p>
            </div>
        </div>
    </section>
</template>
