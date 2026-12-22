<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import {
    AlertCircleIcon,
    BotIcon,
    CheckIcon,
    CoinsIcon,
    LoaderCircleIcon,
    MessageSquareTextIcon,
    SparklesIcon,
    UserRoundIcon,
    WandSparklesIcon,
} from '@lucide/vue';
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import AvatarNarrator from '@/components/AvatarNarrator.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { AiModeError, aiOffer, nextRolePlayQuestion } from '@/lib/ai-mode';
import type { AiModeConfig } from '@/types';

/**
 * The role-play turn, inside a modal: the tutor asks, the avatar says it, the
 * learner answers in the same field the question card holds.
 *
 * The trigger is only live once a topic is filled, because a question generated
 * from nothing is a question the learner has to decode later. The earlier
 * questions travel with each call so the tutor does not ask the same thing
 * twice. Finishing the conversation is the page's job: it generates feedback
 * for the active question and closes the modal.
 */
const props = withDefaults(
    defineProps<{
        ai?: AiModeConfig;
        topic: string;
        /** The questions already in this session, so the next one differs. */
        asked: string[];
        /** The active question's answer, mirrored with the card's answer field. */
        answer?: string;
        /** The active question's uid, so a recording stays with its answer. */
        answerUid?: string;
        /** Whether AI Mode turns a recording of this answer into words on the device. */
        canTranscribe?: boolean;
        /** Whether feedback is being generated for the active question. */
        generatingFeedback?: boolean;
        /** What went wrong while generating feedback, if anything. */
        feedbackError?: string;
        feedbackPlansUrl?: string | null;
    }>(),
    {
        answer: '',
        answerUid: undefined,
        canTranscribe: false,
        generatingFeedback: false,
        feedbackError: '',
        feedbackPlansUrl: null,
    },
);

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
    (event: 'question', value: string): void;
    (event: 'update:answer', value: string): void;
    (event: 'finish'): void;
}>();

const role = ref('');
const question = ref('');
const cost = ref('');
const asking = ref(false);
const refusal = ref('');
const refusalPlansUrl = ref<string | null>(null);
const narrator = ref<InstanceType<typeof AvatarNarrator> | null>(null);

const offer = computed(() => aiOffer(props.ai, 'role_play_question'));
const hasTopic = computed(() => props.topic.trim().length > 0);
const askedOne = computed(() => question.value.trim() !== '');
const canFinish = computed(() => props.answer.trim() !== '');
const recorderStorageKey = computed(() =>
    props.answerUid === undefined
        ? undefined
        : `role-play-recorder-${props.answerUid}`,
);

/** The words already in the answer before a live transcript began. */
const liveBaseText = ref<string | null>(null);

function appendSpokenText(base: string, words: string): string {
    const text = words.trim();

    if (text === '') {
        return base;
    }

    return base.trim() === '' ? text : `${base}\n${text}`;
}

function addSpokenWords(words: string): void {
    if (words.trim() === '') {
        return;
    }

    const base = liveBaseText.value ?? props.answer;
    liveBaseText.value = null;
    emit('update:answer', appendSpokenText(base, words));
}

function applyLiveTranscript(words: string): void {
    const text = words.trim();

    if (text === '') {
        return;
    }

    if (liveBaseText.value === null) {
        liveBaseText.value = props.answer;
    }

    emit('update:answer', appendSpokenText(liveBaseText.value, text));
}

/** Put the cursor in the answer once the tutor has finished reading the question. */
function focusAnswer(): void {
    document.getElementById('role-play-answer')?.focus();
}

watch(open, (isOpen) => {
    if (!isOpen) {
        liveBaseText.value = null;
    }
});

/** Open the conversation, asking the first question when there is none yet. */
function openRolePlay(): void {
    if (offer.value !== 'available' || !hasTopic.value) {
        return;
    }

    const alreadyOpen = open.value;

    open.value = true;

    if (!askedOne.value || alreadyOpen) {
        void ask();

        return;
    }

    void nextTick(() => focusAnswer());
}

function onAnswerInput(value: string | number): void {
    emit('update:answer', String(value));
}

function finish(): void {
    if (props.generatingFeedback || !canFinish.value) {
        return;
    }

    emit('finish');
}

/** The answer stays put while feedback is in flight, so the modal cannot leave. */
function changeOpen(value: boolean): void {
    if (!value && props.generatingFeedback) {
        return;
    }

    open.value = value;
}

async function ask(): Promise<void> {
    if (offer.value !== 'available' || !hasTopic.value || asking.value) {
        return;
    }

    asking.value = true;
    refusal.value = '';
    refusalPlansUrl.value = null;
    cost.value = '';
    liveBaseText.value = null;

    try {
        const answer = await nextRolePlayQuestion(
            props.topic.trim(),
            props.asked,
        );

        role.value = answer.role;
        question.value = answer.question;
        cost.value = `${answer.credits_used} credits used · ${answer.balance} left`;
        emit('question', answer.question);

        // The learner asked to be spoken to, so the answer is read as it lands.
        await nextTick();
        const reading = narrator.value?.play() ?? false;

        if (!reading) {
            focusAnswer();
        }
    } catch (caught) {
        if (caught instanceof AiModeError) {
            refusal.value = caught.message;
            refusalPlansUrl.value = caught.plansUrl;
        } else {
            refusal.value =
                'AI Mode is not answering right now. Please try again in a moment.';
        }
    } finally {
        asking.value = false;
    }
}
</script>

<template>
    <div v-if="offer !== 'hidden'">
        <div
            class="rounded-xl border border-primary/20 bg-gradient-to-br from-primary/5 via-background to-muted/30 p-3.5 shadow-xs transition-colors sm:p-4"
        >
            <div class="flex flex-wrap items-center gap-3">
                <div
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary ring-1 ring-primary/15"
                    aria-hidden="true"
                >
                    <BotIcon class="size-5" />
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5">
                        <p class="text-sm font-semibold tracking-tight">
                            AI role-play
                        </p>
                        <SparklesIcon
                            class="size-3.5 text-primary"
                            aria-hidden="true"
                        />
                    </div>
                    <p
                        v-if="offer === 'available' && hasTopic"
                        class="text-xs text-muted-foreground"
                    >
                        Practise a spoken turn with an AI tutor on this topic.
                    </p>
                    <p
                        v-else-if="offer === 'available' && !hasTopic"
                        class="text-xs text-muted-foreground"
                    >
                        Add a topic first — the tutor writes the question from
                        it.
                    </p>
                    <p
                        v-else-if="offer === 'unavailable'"
                        class="text-xs text-muted-foreground"
                    >
                        Ask an administrator to configure this AI feature.
                    </p>
                </div>

                <a
                    v-if="offer === 'out_of_credits'"
                    :href="props.ai?.plans_url ?? '#'"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-warning-border bg-warning-muted px-3 py-1.5 text-xs font-medium text-warning-foreground underline-offset-2 hover:underline md:min-h-9"
                >
                    <CoinsIcon class="size-3.5 shrink-0" aria-hidden="true" />
                    You are out of AI credits — see plans
                </a>

                <Button
                    v-else
                    type="button"
                    variant="outline"
                    size="sm"
                    class="min-h-11 shrink-0 border-primary/30 bg-background/80 hover:bg-primary/5 hover:text-primary md:min-h-9"
                    :disabled="offer !== 'available' || !hasTopic || asking"
                    data-role-play-ask
                    @click="openRolePlay"
                >
                    <LoaderCircleIcon
                        v-if="asking"
                        class="animate-spin text-primary"
                        aria-hidden="true"
                    />
                    <WandSparklesIcon
                        v-else
                        class="text-primary"
                        aria-hidden="true"
                    />
                    {{ askedOne ? 'Continue role-play' : 'Ask a question' }}
                </Button>
            </div>
        </div>

        <Dialog :open="open" @update:open="changeOpen">
            <DialogContent
                class="max-h-[90dvh] gap-5 overflow-y-auto p-5 sm:max-w-xl sm:p-6"
                data-role-play-dialog
            >
                <DialogHeader>
                    <div class="flex items-start gap-3 pr-6">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary ring-1 ring-primary/20"
                            aria-hidden="true"
                        >
                            <BotIcon class="size-5" />
                        </div>
                        <div class="space-y-1 text-left">
                            <DialogTitle class="flex items-center gap-1.5">
                                AI role-play
                                <SparklesIcon
                                    class="size-4 text-primary"
                                    aria-hidden="true"
                                />
                            </DialogTitle>
                            <DialogDescription>
                                {{
                                    askedOne
                                        ? `You are practising with ${role}.`
                                        : 'Your tutor is getting ready to ask a question.'
                                }}
                            </DialogDescription>
                        </div>
                    </div>
                </DialogHeader>

                <div class="space-y-4">
                    <div
                        v-if="asking"
                        role="status"
                        class="flex items-center gap-3 rounded-xl border border-primary/20 bg-primary/5 px-4 py-3 text-sm font-medium text-foreground"
                    >
                        <LoaderCircleIcon
                            class="size-4 shrink-0 animate-spin text-primary"
                            aria-hidden="true"
                        />
                        <span>Asking the tutor…</span>
                    </div>

                    <div
                        v-if="refusal !== ''"
                        role="alert"
                        class="flex items-start gap-2.5 rounded-xl border border-destructive-border bg-destructive-muted px-3.5 py-2.5 text-xs text-destructive"
                    >
                        <AlertCircleIcon
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <p class="leading-relaxed">
                            {{ refusal }}
                            <a
                                v-if="refusalPlansUrl !== null"
                                :href="refusalPlansUrl"
                                class="ml-1 font-semibold underline underline-offset-2"
                                >See plans</a
                            >
                        </p>
                    </div>

                    <Button
                        v-if="!askedOne && !asking && refusal !== ''"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 border-primary/30 md:min-h-9"
                        :disabled="offer !== 'available' || !hasTopic"
                        @click="ask"
                    >
                        <SparklesIcon
                            class="text-primary"
                            aria-hidden="true"
                        />
                        Try again
                    </Button>

                    <div v-if="askedOne" class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border border-primary/20 bg-primary/5 px-2.5 py-1 text-xs font-medium text-foreground"
                            >
                                <UserRoundIcon
                                    class="size-3.5 text-primary"
                                    aria-hidden="true"
                                />
                                You are talking with {{ role }}.
                            </span>

                            <span
                                v-if="cost !== ''"
                                class="inline-flex items-center gap-1.5 rounded-full border bg-muted/50 px-2.5 py-1 text-xs text-muted-foreground"
                            >
                                <CoinsIcon
                                    class="size-3 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ cost }}
                            </span>
                        </div>

                        <div class="rounded-xl border bg-muted/25 p-3.5 sm:p-4">
                            <AvatarNarrator
                                ref="narrator"
                                :text="question"
                                label="the tutor’s question"
                                @reading-ended="focusAnswer"
                            />
                        </div>

                        <div class="space-y-2">
                            <label
                                for="role-play-answer"
                                class="flex items-center gap-1.5 text-sm font-medium"
                            >
                                <MessageSquareTextIcon
                                    class="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                My answer
                            </label>
                            <Textarea
                                id="role-play-answer"
                                data-role-play-answer
                                class="min-h-28 resize-y bg-background"
                                placeholder="Type your answer…"
                                :model-value="props.answer"
                                :disabled="props.generatingFeedback"
                                @update:model-value="onAnswerInput"
                            />
                            <AnswerRecorder
                                :key="props.answerUid ?? 'role-play'"
                                label="Record an answer to the role-play question"
                                :storage-key="recorderStorageKey"
                                :can-transcribe="props.canTranscribe"
                                @transcript="addSpokenWords"
                                @transcript-live="applyLiveTranscript"
                            />
                        </div>

                        <div
                            v-if="props.feedbackError !== ''"
                            role="alert"
                            class="flex items-start gap-2.5 rounded-xl border border-destructive-border bg-destructive-muted px-3.5 py-2.5 text-xs font-medium text-destructive"
                        >
                            <AlertCircleIcon
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <p class="leading-relaxed">
                                {{ props.feedbackError }}
                                <a
                                    v-if="props.feedbackPlansUrl !== null"
                                    :href="props.feedbackPlansUrl"
                                    class="ml-1 font-semibold underline underline-offset-2"
                                    >See plans</a
                                >
                            </p>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="min-h-11 border-primary/25 hover:bg-primary/5 hover:text-primary md:min-h-9"
                            :disabled="
                                offer !== 'available' ||
                                asking ||
                                props.generatingFeedback
                            "
                            data-role-play-ask-another
                            @click="ask"
                        >
                            <LoaderCircleIcon
                                v-if="asking"
                                class="animate-spin text-primary"
                                aria-hidden="true"
                            />
                            <WandSparklesIcon
                                v-else
                                class="text-primary"
                                aria-hidden="true"
                            />
                            {{ asking ? 'Asking…' : 'Ask another question' }}
                        </Button>
                    </div>
                </div>

                <DialogFooter class="border-t pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 md:min-h-9"
                        :disabled="props.generatingFeedback"
                        data-role-play-close
                        @click="open = false"
                    >
                        Close
                    </Button>

                    <Button
                        v-if="canFinish"
                        type="button"
                        class="min-h-11 md:min-h-9"
                        :disabled="props.generatingFeedback"
                        data-role-play-finish
                        @click="finish"
                    >
                        <LoaderCircleIcon
                            v-if="props.generatingFeedback"
                            class="animate-spin"
                            aria-hidden="true"
                        />
                        <CheckIcon v-else aria-hidden="true" />
                        {{
                            props.generatingFeedback
                                ? 'Generating feedback…'
                                : 'Finish Conversation'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
