<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowRightIcon,
    BookOpenTextIcon,
    CheckIcon,
    MessageSquareIcon,
    MicIcon,
    RotateCcwIcon,
    SparklesIcon,
    StarIcon,
    Volume2Icon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DEMO_SCENARIOS } from '@/data/landing';
import { register } from '@/routes';

type DemoTab = 'roleplay' | 'feedback' | 'collections' | 'review';

const demoTabs: { id: DemoTab; label: string; tier: 'Free' | 'Premium' }[] = [
    { id: 'roleplay', label: '1. AI Role-Play', tier: 'Premium' },
    { id: 'feedback', label: '2. Corrections & Phrasing', tier: 'Premium' },
    { id: 'collections', label: '3. Collections & Notebooks', tier: 'Free' },
    { id: 'review', label: '4. Smart Review', tier: 'Premium' },
];

const activeTab = ref<DemoTab>('roleplay');
const selectedScenarioId = ref(DEMO_SCENARIOS[0].id);

const activeScenario = computed(
    () =>
        DEMO_SCENARIOS.find((item) => item.id === selectedScenarioId.value) ??
        DEMO_SCENARIOS[0],
);

// Simulated word-by-word read-aloud highlight preview for AI Role-Play tab
const highlightedWordIndex = ref<number | null>(null);
let highlightTimer: number | null = null;

const questionWords = computed(() => activeScenario.value.question.split(' '));

function stopHighlightPreview(): void {
    if (highlightTimer !== null) {
        window.clearInterval(highlightTimer);
        highlightTimer = null;
    }

    highlightedWordIndex.value = null;
}

function playAvatarQuestionPreview(): void {
    stopHighlightPreview();
    let index = 0;
    highlightedWordIndex.value = 0;

    highlightTimer = window.setInterval(() => {
        index += 1;

        if (index >= questionWords.value.length) {
            stopHighlightPreview();

            return;
        }

        highlightedWordIndex.value = index;
    }, 220);
}

// Interactive Collections preview state
const collectionSource = ref<'all' | 'sessions' | 'notebooks'>('all');
const collectionItems = ref([
    {
        id: 1,
        word: 'hectic',
        meaning: 'very busy and full of activity',
        source: 'Session · Café small talk',
        kind: 'sessions' as const,
        starred: true,
        status: 'Still difficult' as 'Learning' | 'Still difficult' | 'Learned',
    },
    {
        id: 2,
        word: 'bank',
        meaning: 'river edge, raised ground beside water',
        source: 'Notebook · Nature reading',
        kind: 'notebooks' as const,
        starred: false,
        status: 'Learning' as 'Learning' | 'Still difficult' | 'Learned',
    },
    {
        id: 3,
        word: 'within walking distance',
        meaning: 'close enough to walk to comfortably',
        source: 'Session · Asking directions',
        kind: 'sessions' as const,
        starred: true,
        status: 'Learned' as 'Learning' | 'Still difficult' | 'Learned',
    },
]);

const visibleCollectionItems = computed(() => {
    if (collectionSource.value === 'all') {
        return collectionItems.value;
    }

    return collectionItems.value.filter(
        (item) => item.kind === collectionSource.value,
    );
});

function toggleCollectionStar(id: number): void {
    const item = collectionItems.value.find((entry) => entry.id === id);

    if (item) {
        item.starred = !item.starred;
    }
}

// Interactive Smart Review flashcard preview state
const reviewRevealed = ref(false);
const reviewRatingNote = ref('');

function rateReviewPreview(rating: 'Hard' | 'Okay' | 'Easy'): void {
    if (rating === 'Hard') {
        reviewRatingNote.value =
            'Marked Hard — scheduled to return sooner in your daily review.';
    } else if (rating === 'Okay') {
        reviewRatingNote.value =
            'Marked Okay — kept in steady rotation over the next few days.';
    } else {
        reviewRatingNote.value =
            'Marked Easy — spaced further out so you focus on harder items.';
    }
}

function resetReviewPreview(): void {
    reviewRevealed.value = false;
    reviewRatingNote.value = '';
}

onBeforeUnmount(() => {
    stopHighlightPreview();
});
</script>

<template>
    <section
        id="demo"
        aria-labelledby="solution-heading"
        class="border-b border-border/60 bg-muted/30 py-16 sm:py-24"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <!-- Section 4: Solution Introduction -->
            <div class="mx-auto max-w-3xl text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-primary uppercase sm:text-sm"
                >
                    Meet Spoken English Companion
                </p>
                <h2
                    id="solution-heading"
                    class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl lg:text-4xl"
                >
                    Your Personal English Speaking Partner – Available Whenever
                    You Need Practice.
                </h2>
                <p
                    class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                >
                    See how easy it is to practise speaking English, capture
                    mistakes and natural expressions in one organized workspace,
                    and revisit them until speaking feels automatic.
                </p>
            </div>

            <!-- Section 6: Interactive Product Demonstration -->
            <div class="mt-10 lg:mt-12">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-t-2xl border border-b-0 border-border bg-card px-4 py-3 sm:px-6"
                >
                    <div>
                        <p class="text-sm font-semibold text-foreground">
                            Interactive App Walkthrough
                        </p>
                        <p class="text-xs text-muted-foreground">
                            See How Easy It Is to Practise Speaking English —
                            explore real screens below.
                        </p>
                    </div>

                    <div
                        class="flex flex-wrap gap-1.5"
                        role="tablist"
                        aria-label="Product demonstration steps"
                    >
                        <button
                            v-for="tab in demoTabs"
                            :key="tab.id"
                            type="button"
                            role="tab"
                            :aria-selected="activeTab === tab.id"
                            :class="[
                                'inline-flex min-h-9 items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition-colors focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                activeTab === tab.id
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted text-muted-foreground hover:text-foreground',
                            ]"
                            @click="activeTab = tab.id"
                        >
                            <span>{{ tab.label }}</span>
                            <span
                                :class="[
                                    'rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase',
                                    activeTab === tab.id
                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                        : tab.tier === 'Premium'
                                          ? 'bg-primary/15 text-primary'
                                          : 'bg-background text-muted-foreground',
                                ]"
                            >
                                {{ tab.tier }}
                            </span>
                        </button>
                    </div>
                </div>

                <div
                    class="rounded-b-2xl border border-border bg-card p-4 shadow-sm sm:p-6"
                >
                    <!-- Scenario Selector Bar for Tabs 1 & 2 -->
                    <div
                        v-if="
                            activeTab === 'roleplay' || activeTab === 'feedback'
                        "
                        class="mb-5 flex flex-wrap items-center gap-2 border-b border-border pb-4"
                    >
                        <span class="text-xs font-medium text-muted-foreground">
                            Try a scenario:
                        </span>
                        <button
                            v-for="scenario in DEMO_SCENARIOS"
                            :key="scenario.id"
                            type="button"
                            :class="[
                                'rounded-full border px-3 py-1 text-xs font-medium transition-colors focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                selectedScenarioId === scenario.id
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-background text-muted-foreground hover:text-foreground',
                            ]"
                            @click="
                                selectedScenarioId = scenario.id;
                                stopHighlightPreview();
                            "
                        >
                            {{ scenario.topic }}
                        </button>
                    </div>

                    <!-- TAB 1: AI Role-Play & Speaking Avatar -->
                    <div
                        v-if="activeTab === 'roleplay'"
                        class="grid gap-6 lg:grid-cols-12"
                    >
                        <div class="space-y-4 lg:col-span-7">
                            <div
                                class="rounded-xl border border-border bg-muted/25 p-4"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <div class="flex items-center gap-2">
                                        <SparklesIcon
                                            class="size-4 text-primary"
                                            aria-hidden="true"
                                        />
                                        <span class="text-sm font-semibold">
                                            AI role-play ·
                                            {{ activeScenario.role }}
                                        </span>
                                    </div>
                                    <Badge variant="secondary">PREMIUM</Badge>
                                </div>

                                <p
                                    class="mt-3 text-sm leading-relaxed text-foreground"
                                >
                                    <span
                                        v-for="(word, idx) in questionWords"
                                        :key="`${activeScenario.id}-${idx}`"
                                        :class="[
                                            'rounded px-0.5 transition-colors',
                                            highlightedWordIndex === idx
                                                ? 'bg-primary/25 text-foreground underline decoration-primary decoration-2 underline-offset-4'
                                                : '',
                                        ]"
                                    >
                                        {{ word }}
                                        <template
                                            v-if="
                                                idx < questionWords.length - 1
                                            "
                                        >
                                            {{ ' ' }}
                                        </template>
                                    </span>
                                </p>

                                <div
                                    class="mt-4 flex flex-wrap items-center gap-2"
                                >
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        @click="playAvatarQuestionPreview"
                                    >
                                        <Volume2Icon aria-hidden="true" />
                                        Preview word highlighting
                                    </Button>
                                    <span class="text-xs text-muted-foreground">
                                        Real AI Mode speaks via 3D avatar (human
                                        or anime style)
                                    </span>
                                </div>
                            </div>

                            <div class="rounded-xl border border-border p-4">
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <p
                                        class="text-xs font-medium text-muted-foreground"
                                    >
                                        Your spoken or typed answer
                                    </p>
                                    <span
                                        class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                    >
                                        <MicIcon
                                            class="size-3.5 text-primary"
                                            aria-hidden="true"
                                        />
                                        In-browser voice transcription
                                    </span>
                                </div>
                                <p class="mt-2 text-sm text-foreground">
                                    "{{ activeScenario.learnerAnswer }}"
                                </p>
                                <div class="mt-4 flex justify-end">
                                    <Button
                                        type="button"
                                        size="sm"
                                        @click="activeTab = 'feedback'"
                                    >
                                        See Instant Corrections
                                        <ArrowRightIcon aria-hidden="true" />
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <div class="lg:col-span-5">
                            <Card class="h-full border-primary/20 bg-primary/5">
                                <CardHeader>
                                    <CardTitle class="text-base">
                                        How AI Mode fits real practice
                                    </CardTitle>
                                </CardHeader>
                                <CardContent
                                    class="space-y-3 text-sm text-muted-foreground"
                                >
                                    <p>
                                        Choose a scenario—or ask AI Mode for
                                        topic suggestions when you are unsure
                                        what to talk about.
                                    </p>
                                    <p>
                                        Your spoken answer is transcribed right
                                        inside your browser so your audio never
                                        leaves your device.
                                    </p>
                                    <p>
                                        Prefer practising with a human tutor?
                                        Use Free Practice Sessions to paste and
                                        organize your chat in seconds.
                                    </p>
                                </CardContent>
                            </Card>
                        </div>
                    </div>

                    <!-- TAB 2: Instant Corrections & Natural Phrasing -->
                    <div v-else-if="activeTab === 'feedback'" class="space-y-5">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="text-sm font-semibold">
                                Session Feedback · {{ activeScenario.topic }}
                            </p>
                            <div class="flex items-center gap-2">
                                <Badge variant="outline">
                                    Free manual capture
                                </Badge>
                                <Badge variant="secondary">
                                    AI Autofill · PREMIUM
                                </Badge>
                            </div>
                        </div>

                        <!-- Mistakes Table faithfully mirroring MistakesTable.vue -->
                        <div
                            class="overflow-x-auto rounded-xl border border-border"
                        >
                            <table class="w-full text-left text-sm">
                                <thead
                                    class="bg-muted/60 text-xs text-muted-foreground uppercase"
                                >
                                    <tr>
                                        <th class="px-4 py-2.5 font-medium">
                                            What I said
                                        </th>
                                        <th class="px-4 py-2.5 font-medium">
                                            Correction
                                        </th>
                                        <th class="px-4 py-2.5 font-medium">
                                            Why
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-t border-border">
                                        <td
                                            class="px-4 py-3 text-destructive line-through decoration-destructive/60"
                                        >
                                            {{
                                                activeScenario.mistake.whatISaid
                                            }}
                                        </td>
                                        <td
                                            class="px-4 py-3 font-medium text-foreground"
                                        >
                                            {{
                                                activeScenario.mistake
                                                    .correction
                                            }}
                                        </td>
                                        <td
                                            class="px-4 py-3 text-muted-foreground"
                                        >
                                            {{ activeScenario.mistake.why }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div
                                class="rounded-xl border border-primary/25 bg-primary/5 p-4"
                            >
                                <p
                                    class="text-xs font-semibold tracking-wide text-primary uppercase"
                                >
                                    More natural version
                                </p>
                                <p
                                    class="mt-2 text-sm leading-relaxed text-foreground"
                                >
                                    "{{ activeScenario.naturalVersion }}"
                                </p>
                            </div>

                            <div class="rounded-xl border border-border p-4">
                                <p
                                    class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                                >
                                    Saved Vocabulary & Phrases
                                </p>
                                <ul class="mt-2 space-y-1.5 text-sm">
                                    <li
                                        v-for="vocab in activeScenario.vocabulary"
                                        :key="vocab.word"
                                    >
                                        <span
                                            class="font-medium text-foreground"
                                        >
                                            {{ vocab.word }}
                                        </span>
                                        <span class="text-muted-foreground">
                                            — {{ vocab.meaning }}
                                        </span>
                                    </li>
                                    <li class="pt-1 text-xs text-primary">
                                        Phrase: {{ activeScenario.phrase }}
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: Collections & Notebooks (Free) -->
                    <div
                        v-else-if="activeTab === 'collections'"
                        class="space-y-4"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <div>
                                <p class="text-sm font-semibold">
                                    Collections · Combined Study Index
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Every session and notebook keeps its own
                                    scoped words—no mixed meanings.
                                </p>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <Button
                                    v-for="source in [
                                        { id: 'all', label: 'All' },
                                        { id: 'sessions', label: 'Sessions' },
                                        { id: 'notebooks', label: 'Notebooks' },
                                    ] as const"
                                    :key="source.id"
                                    type="button"
                                    size="sm"
                                    :variant="
                                        collectionSource === source.id
                                            ? 'default'
                                            : 'outline'
                                    "
                                    @click="collectionSource = source.id"
                                >
                                    {{ source.label }}
                                </Button>
                            </div>
                        </div>

                        <div class="grid gap-2.5">
                            <div
                                v-for="item in visibleCollectionItems"
                                :key="item.id"
                                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-3.5"
                            >
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="font-medium text-foreground"
                                        >
                                            {{ item.word }}
                                        </span>
                                        <Badge
                                            variant="outline"
                                            class="text-[11px]"
                                        >
                                            {{ item.source }}
                                        </Badge>
                                    </div>
                                    <p
                                        class="mt-1 text-sm text-muted-foreground"
                                    >
                                        {{ item.meaning }}
                                    </p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <Badge
                                        :variant="
                                            item.status === 'Learned'
                                                ? 'secondary'
                                                : 'outline'
                                        "
                                    >
                                        {{ item.status }}
                                    </Badge>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        :aria-label="
                                            item.starred
                                                ? `Unstar ${item.word}`
                                                : `Star ${item.word}`
                                        "
                                        @click="toggleCollectionStar(item.id)"
                                    >
                                        <StarIcon
                                            :class="[
                                                'size-4',
                                                item.starred
                                                    ? 'fill-amber-400 text-amber-500'
                                                    : 'text-muted-foreground',
                                            ]"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 4: Smart Review (Premium) -->
                    <div v-else class="grid gap-6 lg:grid-cols-12">
                        <div class="lg:col-span-7">
                            <div
                                class="rounded-xl border border-border bg-muted/20 p-5 text-center"
                            >
                                <div
                                    class="flex items-center justify-between text-xs text-muted-foreground"
                                >
                                    <span>Daily Review · Flashcard 1 of 8</span>
                                    <Badge variant="secondary">PREMIUM</Badge>
                                </div>

                                <div class="my-8">
                                    <p
                                        class="text-xs text-muted-foreground uppercase"
                                    >
                                        From "Ordering at a café"
                                    </p>
                                    <p
                                        class="mt-2 text-2xl font-semibold text-foreground"
                                    >
                                        hectic
                                    </p>

                                    <div
                                        v-if="reviewRevealed"
                                        class="mx-auto mt-4 max-w-md rounded-xl border border-primary/25 bg-card p-4 text-left"
                                    >
                                        <p
                                            class="text-sm font-medium text-foreground"
                                        >
                                            very busy and full of activity
                                        </p>
                                        <p
                                            class="mt-1 text-xs text-muted-foreground"
                                        >
                                            "Yeah, it has been a pretty hectic
                                            week."
                                        </p>
                                    </div>

                                    <Button
                                        v-else
                                        type="button"
                                        class="mt-5"
                                        @click="reviewRevealed = true"
                                    >
                                        Show answer
                                    </Button>
                                </div>

                                <div
                                    v-if="reviewRevealed"
                                    class="flex flex-wrap items-center justify-center gap-2"
                                >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="rateReviewPreview('Hard')"
                                    >
                                        Hard
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="rateReviewPreview('Okay')"
                                    >
                                        Okay
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        @click="rateReviewPreview('Easy')"
                                    >
                                        <CheckIcon aria-hidden="true" />
                                        Easy
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        @click="resetReviewPreview"
                                    >
                                        <RotateCcwIcon aria-hidden="true" />
                                        Reset
                                    </Button>
                                </div>

                                <p
                                    v-if="reviewRatingNote"
                                    class="mt-3 text-xs font-medium text-primary"
                                    role="status"
                                >
                                    {{ reviewRatingNote }}
                                </p>
                            </div>
                        </div>

                        <div class="lg:col-span-5">
                            <Card class="h-full">
                                <CardHeader>
                                    <CardTitle
                                        class="flex items-center gap-2 text-base"
                                    >
                                        <BookOpenTextIcon
                                            class="size-4 text-primary"
                                            aria-hidden="true"
                                        />
                                        Four exercise styles
                                    </CardTitle>
                                </CardHeader>
                                <CardContent
                                    class="space-y-2.5 text-sm text-muted-foreground"
                                >
                                    <p>
                                        <strong class="text-foreground">
                                            Flashcards:
                                        </strong>
                                        Recall words and phrases in context.
                                    </p>
                                    <p>
                                        <strong class="text-foreground">
                                            Fix-the-Mistake:
                                        </strong>
                                        Rewrite sentences you got wrong before.
                                    </p>
                                    <p>
                                        <strong class="text-foreground">
                                            Say-It-Again:
                                        </strong>
                                        Answer a past question aloud and compare
                                        with your natural version.
                                    </p>
                                    <p>
                                        <strong class="text-foreground">
                                            Fill-in-the-Blank:
                                        </strong>
                                        Test recall inside real sentences.
                                    </p>
                                </CardContent>
                            </Card>
                        </div>
                    </div>

                    <div
                        class="mt-6 flex flex-col items-center justify-between gap-3 border-t border-border pt-4 sm:flex-row"
                    >
                        <p class="text-xs text-muted-foreground">
                            Ready to try it with your own conversations? Create
                            your private account in under a minute.
                        </p>
                        <Button size="sm" as-child>
                            <Link :href="register.url()">
                                <MessageSquareIcon aria-hidden="true" />
                                Start Free Account
                            </Link>
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
