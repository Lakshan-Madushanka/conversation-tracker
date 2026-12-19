<script setup lang="ts">
import {
    BookOpenTextIcon,
    CheckCircle2Icon,
    FlameIcon,
    FolderSearchIcon,
    MicIcon,
    SparklesIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { CORE_FEATURES } from '@/data/landing';

const freeHighlights = [
    'Unlimited Practice Sessions with Mistakes table, Vocabulary, Phrases, Grammar & Natural Version',
    'Guided "Paste in Order" mode & rich-text autosaving editors',
    'Personal Notebooks for words and grammar from books & videos',
    'Combined Collections index with stars, status & personal notes',
    'Read-aloud playback with word-by-word highlighting',
    'Spreadsheet import and full personal data export anytime',
];

const premiumHighlights = [
    'AI Conversation Partner with contextual role-play & topic ideas',
    'Speaking 3D avatar (human or anime style) + in-browser voice input',
    'One-click AI Feedback Autofill for mistakes, vocabulary & phrasing',
    'Daily 5-minute Smart Review & Quick Review (4 exercise types)',
    'Custom Reviews with repeatable attempts & snapshot history',
    'Practice streaks, total practice days & recurring mistakes charts',
];
</script>

<template>
    <section
        id="features"
        aria-labelledby="features-heading"
        class="border-b border-border/60 bg-background py-16 sm:py-24"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-primary uppercase sm:text-sm"
                >
                    Features & Benefits
                </p>
                <h2
                    id="features-heading"
                    class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl lg:text-4xl"
                >
                    Everything You Need to Turn Knowledge Into Spoken Fluency
                </h2>
                <p
                    class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                >
                    Start free with structured practice logs, Notebooks, and
                    Collections—and add Premium whenever you want AI speaking
                    practice, Smart Review, and Progress insights.
                </p>
            </div>

            <!-- Alternating Spotlight 1: Free Core Workspace -->
            <div
                class="mt-12 grid items-center gap-8 rounded-2xl border border-border bg-card p-6 sm:p-8 lg:mt-16 lg:grid-cols-12"
            >
                <div class="lg:col-span-6">
                    <div class="flex items-center gap-2">
                        <Badge variant="outline">FREE FOREVER</Badge>
                        <span class="text-xs text-muted-foreground">
                            No card required
                        </span>
                    </div>
                    <h3
                        class="mt-3 text-xl font-semibold tracking-tight sm:text-2xl"
                    >
                        A Calm Home for Every Conversation & Notebook
                    </h3>
                    <p
                        class="mt-2 text-sm leading-relaxed text-muted-foreground"
                    >
                        Whether you practise with a tutor, a friend, or an
                        external chat tool, capture questions, mistakes, and
                        useful language in seconds instead of losing them in
                        spreadsheets.
                    </p>

                    <ul class="mt-5 space-y-2.5 text-sm">
                        <li
                            v-for="item in freeHighlights"
                            :key="item"
                            class="flex items-start gap-2.5"
                        >
                            <CheckCircle2Icon
                                class="mt-0.5 size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span class="text-foreground">{{ item }}</span>
                        </li>
                    </ul>
                </div>

                <!-- Authentic UI preview of Session + Collections -->
                <div class="lg:col-span-6">
                    <div
                        class="space-y-3 rounded-xl border border-border bg-muted/35 p-4"
                    >
                        <div
                            class="flex items-center justify-between rounded-lg border border-border bg-background px-3.5 py-2.5"
                        >
                            <div class="flex items-center gap-2">
                                <FolderSearchIcon
                                    class="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                <span class="text-sm font-medium">
                                    Library · 14 saved sessions
                                </span>
                            </div>
                            <span class="text-xs text-muted-foreground">
                                Autosaved
                            </span>
                        </div>

                        <div
                            class="rounded-lg border border-border bg-background p-4"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-medium text-primary">
                                    Practice Session · Travel
                                </span>
                                <Badge variant="outline" class="text-[10px]">
                                    Finished
                                </Badge>
                            </div>
                            <p class="mt-2 text-sm font-medium text-foreground">
                                "Is the museum far from the hotel?"
                            </p>
                            <div
                                class="mt-3 grid grid-cols-3 gap-2 text-center text-xs"
                            >
                                <div class="rounded-md bg-muted px-2 py-1.5">
                                    <span class="font-semibold text-foreground">
                                        6
                                    </span>
                                    <span class="block text-muted-foreground">
                                        Words
                                    </span>
                                </div>
                                <div class="rounded-md bg-muted px-2 py-1.5">
                                    <span class="font-semibold text-foreground">
                                        3
                                    </span>
                                    <span class="block text-muted-foreground">
                                        Phrases
                                    </span>
                                </div>
                                <div class="rounded-md bg-muted px-2 py-1.5">
                                    <span class="font-semibold text-foreground">
                                        2
                                    </span>
                                    <span class="block text-muted-foreground">
                                        Mistakes
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div
                            class="flex items-center justify-between rounded-lg border border-border bg-background px-3.5 py-2.5 text-xs"
                        >
                            <span class="flex items-center gap-2 font-medium">
                                <BookOpenTextIcon
                                    class="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                Notebook · Everyday Reading
                            </span>
                            <span class="text-muted-foreground">
                                Own word scope
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Alternating Spotlight 2: Premium AI Mode, Review & Progress -->
            <div
                class="mt-8 grid items-center gap-8 rounded-2xl border border-primary/25 bg-primary/[0.03] p-6 sm:p-8 lg:grid-cols-12"
            >
                <div class="order-2 lg:order-1 lg:col-span-6">
                    <div
                        class="space-y-3 rounded-xl border border-primary/20 bg-card p-4"
                    >
                        <div class="flex items-center justify-between">
                            <span
                                class="inline-flex items-center gap-1.5 text-sm font-semibold"
                            >
                                <MicIcon
                                    class="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                AI Mode · Role-Play & Avatar
                            </span>
                            <Badge variant="secondary">PREMIUM</Badge>
                        </div>

                        <div
                            class="rounded-lg border border-border bg-muted/30 p-3.5 text-xs"
                        >
                            <p class="font-medium text-foreground">
                                Speaking Avatar asks:
                            </p>
                            <p class="mt-1 text-muted-foreground">
                                "What would you say if your flight was delayed
                                by two hours?"
                            </p>
                            <p class="mt-2 text-[11px] text-primary">
                                Word-by-word highlight · Human or Anime GLB
                                avatar
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div
                                class="rounded-lg border border-border bg-background p-3"
                            >
                                <p class="text-xs text-muted-foreground">
                                    Today’s Review
                                </p>
                                <p class="mt-1 text-sm font-semibold">
                                    5 min · 8 items
                                </p>
                            </div>
                            <div
                                class="rounded-lg border border-border bg-background p-3"
                            >
                                <p
                                    class="flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <FlameIcon
                                        class="size-3.5 text-primary"
                                        aria-hidden="true"
                                    />
                                    Current Streak
                                </p>
                                <p class="mt-1 text-sm font-semibold">
                                    Daily Activity
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="order-1 lg:order-2 lg:col-span-6">
                    <div class="flex items-center gap-2">
                        <Badge>PREMIUM</Badge>
                        <span class="text-xs text-muted-foreground">
                            7-day card-free trial included
                        </span>
                    </div>
                    <h3
                        class="mt-3 text-xl font-semibold tracking-tight sm:text-2xl"
                    >
                        Practise Anytime With AI Role-Play, Smart Review &
                        Progress
                    </h3>
                    <p
                        class="mt-2 text-sm leading-relaxed text-muted-foreground"
                    >
                        When you want an interactive speaking partner on demand,
                        Premium unlocks AI conversations, instant sentence
                        autofill, spaced-repetition reviews, and progress
                        tracking.
                    </p>

                    <ul class="mt-5 space-y-2.5 text-sm">
                        <li
                            v-for="item in premiumHighlights"
                            :key="item"
                            class="flex items-start gap-2.5"
                        >
                            <SparklesIcon
                                class="mt-0.5 size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span class="text-foreground">{{ item }}</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Structured 6-Capability Matrix (What / How / Why) -->
            <div class="mt-14">
                <h3 class="text-lg font-semibold tracking-tight sm:text-xl">
                    How Each Capability Helps You Speak Better
                </h3>
                <div class="mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="feature in CORE_FEATURES"
                        :key="feature.title"
                        class="flex flex-col justify-between rounded-xl border border-border bg-card p-5"
                    >
                        <div>
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <h4 class="text-base font-semibold">
                                    {{ feature.title }}
                                </h4>
                                <Badge
                                    :variant="
                                        feature.tier === 'Premium'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="shrink-0 text-[10px] uppercase"
                                >
                                    {{ feature.tier }}
                                </Badge>
                            </div>
                            <p
                                class="mt-2.5 text-sm leading-relaxed text-foreground"
                            >
                                {{ feature.whatItDoes }}
                            </p>
                            <p
                                class="mt-2 text-xs leading-relaxed text-muted-foreground"
                            >
                                <strong class="text-foreground">
                                    How it works:
                                </strong>
                                {{ feature.howItWorks }}
                            </p>
                        </div>

                        <p
                            class="mt-4 border-t border-border pt-3 text-xs leading-relaxed text-primary"
                        >
                            <strong>Why it helps:</strong>
                            {{ feature.whyItHelps }}
                        </p>
                    </article>
                </div>
            </div>
        </div>
    </section>
</template>
