<script setup lang="ts">
import { computed, ref } from 'vue';
import { LoaderCircleIcon, LockIcon, SparklesIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { feedbackFromAi } from '@/lib/ai-feedback';
import {
    AiModeError,
    aiOffer,
    autofillQuestionFeedback,
    lockQuestion,
    unlockQuestion,
} from '@/lib/ai-mode';
import type {
    AiLockTarget,
    AiModeConfig,
    AiTurnContext,
    FeedbackValues,
} from '@/types';

/**
 * Marking one answer with the AI, and the lock that follows.
 *
 * The call spends credits, so the panel enables it only when the server says the
 * feature can answer, and refuses to spend them on an empty turn. An unconfigured
 * feature stays visible but disabled. What comes back goes to the page as the five
 * boxes the editor already holds, and the fields lock: the learner has to accept a
 * warning before the AI's words can be changed, which is the difference between a
 * marked answer and one quietly rewritten.
 *
 * The lock lives on the saved question, so the panel asks the page to flush its save
 * first and is honest when that has not happened: the boxes stay locked for the visit
 * and say so, rather than promising a lock that a reload would drop.
 */
const props = defineProps<{
    ai?: AiModeConfig;
    /** The card this panel belongs to, for its accessible names. */
    number: number;
    topic: string;
    /** The words on the card, as text: the AI marks what the learner said. */
    questionText: string;
    answerText: string;
    /** The turns before this one, so the marking reads the scene it belongs to. */
    turns: AiTurnContext[];
    locked: boolean;
    /** Saves the card and reports where it lives on the server. */
    lockTarget: () => Promise<AiLockTarget>;
}>();

const emit = defineEmits<{
    (event: 'filled', values: FeedbackValues): void;
    (event: 'lock', locked: boolean): void;
}>();

const busy = ref(false);
const refusal = ref('');
const refusalPlansUrl = ref<string | null>(null);
const cost = ref('');
const lockNote = ref('');
const warning = ref(false);

const offer = computed(() => aiOffer(props.ai, 'feedback_autofill'));

/** A locked card is shown to everyone, since the lock is the reason it is locked. */
const visible = computed(() => props.locked || offer.value !== 'hidden');

/** An empty turn is nothing to mark, and a credit spent on one is wasted. */
const ready = computed(
    () => props.questionText.trim() !== '' && props.answerText.trim() !== '',
);

async function fill(): Promise<void> {
    if (offer.value !== 'available' || !ready.value || busy.value) {
        return;
    }

    busy.value = true;
    reset();

    try {
        const answer = await autofillQuestionFeedback({
            topic: props.topic.trim(),
            question: props.questionText.trim(),
            answer: props.answerText.trim(),
            turns: props.turns,
        });

        emit('filled', feedbackFromAi(answer));
        emit('lock', true);
        cost.value = `${answer.credits_used} credits used · ${answer.balance} left`;

        await holdLock();
    } catch (caught) {
        show(caught);
    } finally {
        busy.value = false;
    }
}

function reset(): void {
    refusal.value = '';
    refusalPlansUrl.value = null;
    cost.value = '';
    lockNote.value = '';
}

/**
 * Record the lock where the page will still see it after a reload. The boxes stay
 * locked either way — the learner asked for the AI's words — so a refusal here is a
 * note about the reload, not a reason to hand the fields back unlocked.
 */
async function holdLock(): Promise<void> {
    const target = await props.lockTarget();

    if (target.sessionId === null || target.questionId === undefined) {
        lockNote.value =
            'This session has not saved yet, so the lock only holds on this page.';

        return;
    }

    try {
        await lockQuestion(target.sessionId, target.questionId);
    } catch {
        lockNote.value =
            'The lock could not be saved, so these boxes stay locked on this page only.';
    }
}

function askUnlock(): void {
    reset();
    warning.value = true;
}

function keepLocked(): void {
    warning.value = false;
}

/** Release the lock only once the learner has read what unlocking lets them do. */
async function release(): Promise<void> {
    if (busy.value) {
        return;
    }

    busy.value = true;
    reset();

    try {
        const target = await props.lockTarget();

        if (target.sessionId !== null && target.questionId !== undefined) {
            await unlockQuestion(target.sessionId, target.questionId);
        }

        emit('lock', false);
        warning.value = false;
    } catch (caught) {
        show(caught);
    } finally {
        busy.value = false;
    }
}

function show(caught: unknown): void {
    if (caught instanceof AiModeError) {
        refusal.value = caught.message;
        refusalPlansUrl.value = caught.plansUrl;

        return;
    }

    refusal.value =
        'AI Mode is not answering right now. Please try again in a moment.';
    refusalPlansUrl.value = null;
}
</script>

<template>
    <div v-if="visible" class="rounded-lg border bg-muted/20 p-3 sm:p-4">
        <div class="flex flex-wrap items-center gap-2">
            <p class="text-sm font-medium">AI feedback</p>

            <a
                v-if="offer === 'out_of_credits' && !props.locked"
                :href="props.ai?.plans_url ?? '#'"
                class="ml-auto text-sm font-medium underline underline-offset-2"
            >
                You are out of AI credits — see plans
            </a>

            <Button
                v-else-if="!props.locked"
                type="button"
                variant="outline"
                size="sm"
                class="ml-auto min-h-11 md:min-h-9"
                :disabled="offer !== 'available' || !ready || busy"
                data-ai-autofill
                @click="fill"
            >
                <LoaderCircleIcon
                    v-if="busy"
                    class="animate-spin"
                    aria-hidden="true"
                />
                <SparklesIcon v-else aria-hidden="true" />
                Mark my answer
            </Button>

            <Button
                v-else
                type="button"
                variant="outline"
                size="sm"
                class="ml-auto min-h-11 md:min-h-9"
                :disabled="busy"
                data-ai-unlock
                @click="askUnlock"
            >
                <LockIcon aria-hidden="true" />
                Unlock to edit
            </Button>
        </div>

        <p
            v-if="!props.locked && offer === 'available' && !ready"
            class="mt-2 text-xs text-muted-foreground"
        >
            Answer the question first — the tutor marks what you said.
        </p>

        <p
            v-if="!props.locked && offer === 'unavailable'"
            class="mt-2 text-xs text-muted-foreground"
        >
            Ask an administrator to configure this AI feature.
        </p>

        <!-- The warning the learner has to accept before an AI-written box can be
            changed, with the choice kept small enough to read on a phone. -->
        <div v-if="warning" class="mt-2 space-y-2">
            <p role="alert" class="text-xs text-muted-foreground">
                Unlocking lets you change feedback the AI wrote for this
                question. Your edits are saved as your own words, and the lock
                is gone when you reload.
            </p>

            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    class="min-h-11 md:min-h-9"
                    :disabled="busy"
                    data-ai-unlock-confirm
                    @click="release"
                >
                    Unlock this question
                </Button>

                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="min-h-11 md:min-h-9"
                    data-ai-unlock-cancel
                    @click="keepLocked"
                >
                    Keep it locked
                </Button>
            </div>
        </div>

        <p
            v-if="props.locked && !warning"
            class="mt-2 text-xs text-muted-foreground"
        >
            The feedback on this question was written by the AI, so the boxes
            are locked.
        </p>

        <p v-if="cost !== ''" class="mt-2 text-xs text-muted-foreground">
            {{ cost }}
        </p>

        <p v-if="lockNote !== ''" class="mt-2 text-xs text-muted-foreground">
            {{ lockNote }}
        </p>

        <p
            v-if="refusal !== ''"
            role="alert"
            class="mt-2 text-xs text-muted-foreground"
        >
            {{ refusal }}
            <a
                v-if="refusalPlansUrl !== null"
                :href="refusalPlansUrl"
                class="font-medium underline underline-offset-2"
                >See plans</a
            >
        </p>
    </div>
</template>
