<script setup lang="ts">
import { CheckIcon, MinusIcon, ShieldCheckIcon } from '@lucide/vue';
import { COMPARISON_ROWS, LEARNING_PRINCIPLES } from '@/data/landing';
</script>

<template>
    <section
        id="why-us"
        aria-labelledby="comparison-heading"
        class="border-b border-border/60 bg-muted/25 py-16 sm:py-24"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <!-- Section 9: Why Choose Our Platform -->
            <div class="mx-auto max-w-2xl text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-primary uppercase sm:text-sm"
                >
                    A Practical Shift
                </p>
                <h2
                    id="comparison-heading"
                    class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl lg:text-4xl"
                >
                    Why Active Conversation Practice Works Better Than Passive
                    Study
                </h2>
                <p
                    class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                >
                    Understanding English on paper and speaking it spontaneously
                    use different skills. Here is how the approach differs.
                </p>
            </div>

            <div
                class="mt-10 overflow-hidden rounded-2xl border border-border bg-card shadow-xs"
            >
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[540px] text-left text-sm">
                        <thead class="border-b border-border bg-muted/50">
                            <tr>
                                <th
                                    class="px-5 py-3.5 font-semibold text-muted-foreground"
                                >
                                    Area
                                </th>
                                <th
                                    class="px-5 py-3.5 font-semibold text-muted-foreground"
                                >
                                    Traditional Learning
                                </th>
                                <th
                                    class="px-5 py-3.5 font-semibold text-primary"
                                >
                                    Spoken English Companion
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="row in COMPARISON_ROWS"
                                :key="row.aspect"
                            >
                                <td
                                    class="px-5 py-4 font-medium text-foreground"
                                >
                                    {{ row.aspect }}
                                </td>
                                <td class="px-5 py-4 text-muted-foreground">
                                    <span class="inline-flex items-start gap-2">
                                        <MinusIcon
                                            class="mt-0.5 size-4 shrink-0 text-muted-foreground/70"
                                            aria-hidden="true"
                                        />
                                        <span>{{ row.traditional }}</span>
                                    </span>
                                </td>
                                <td
                                    class="px-5 py-4 font-medium text-foreground"
                                >
                                    <span class="inline-flex items-start gap-2">
                                        <CheckIcon
                                            class="mt-0.5 size-4 shrink-0 text-primary"
                                            aria-hidden="true"
                                        />
                                        <span>{{ row.companion }}</span>
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Section 10: Honest Learning Philosophy (no fabricated testimonials) -->
            <div class="mt-16">
                <div
                    class="flex flex-col items-start justify-between gap-2 sm:flex-row sm:items-end"
                >
                    <div>
                        <p
                            class="inline-flex items-center gap-1.5 text-xs font-semibold tracking-wider text-primary uppercase"
                        >
                            <ShieldCheckIcon
                                class="size-3.5"
                                aria-hidden="true"
                            />
                            Our Learning Philosophy
                        </p>
                        <h3
                            class="mt-1.5 text-xl font-semibold tracking-tight sm:text-2xl"
                        >
                            Designed for Honest, Sustainable Speaking Habits
                        </h3>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        No gimmicks or exaggerated fluency promises—just tools
                        that support daily practice.
                    </p>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <article
                        v-for="principle in LEARNING_PRINCIPLES"
                        :key="principle.title"
                        class="rounded-xl border border-border bg-card p-5"
                    >
                        <h4 class="text-base font-semibold text-foreground">
                            {{ principle.title }}
                        </h4>
                        <p
                            class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ principle.description }}
                        </p>
                    </article>
                </div>
            </div>
        </div>
    </section>
</template>
