<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    BracesIcon,
    LoaderCircleIcon,
    SparklesIcon,
    Trash2Icon,
} from '@lucide/vue';
import AiFeedbackPanel from '@/components/AiFeedbackPanel.vue';
import AnswerRecorder from '@/components/AnswerRecorder.vue';
import FeedbackBox from '@/components/FeedbackBox.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import SpeechPlayButton from '@/components/SpeechPlayButton.vue';
import UnlockQuestionButton from '@/components/UnlockQuestionButton.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { inAiMode } from '@/lib/ai-mode';
import type { AttentionFocus } from '@/lib/attention';
import { feedbackBoxes, questionHasContent } from '@/lib/feedback';
import { appendSpokenAnswer, richTextToText } from '@/lib/rich-text';
import type {
    AiLockTarget,
    AiModeConfig,
    AiTurnContext,
    FeedbackType,
    FeedbackValue,
    FeedbackValues,
} from '@/types';

const props = withDefaults(
    defineProps<{
        number: number;
        /** Stable client key, used to build field ids that survive reordering. */
        uid: string;
        questionHtml: string;
        answerHtml: string;
        /** The tutor's overall remark about the whole answer, kept apart from the boxes. */
        feedbackHtml: string;
        feedback: FeedbackValues;
        questionError?: string;
        answerError?: string;
        feedbackError?: string;
        feedbackErrors?: Partial<Record<FeedbackType, string>>;
        /** The one row in this question that focus should be moved to. */
        focusTarget?: AttentionFocus | null;
        /** Whether AI Mode turns a recording of this answer into words on the device. */
        canTranscribe?: boolean;
        /** What AI Mode offers this learner, so the card knows whether to ask at all. */
        ai?: AiModeConfig;
        topic?: string;
        /** The turns before this one, sent as the context the marking reads. */
        turns?: AiTurnContext[];
        /** Whether the question and feedback hold words the AI wrote, and so stay locked. */
        aiLocked?: boolean;
        /** Saves the card and reports where it lives, for the lock the panel asks for. */
        lockTarget?: () => Promise<AiLockTarget>;
        /** Whether the answer is waiting for feedback to be generated for it. */
        generateFeedbackVisible?: boolean;
        /** Whether a generation call cannot be started right now. */
        generateFeedbackDisabled?: boolean;
        /** Whether this card is waiting for its feedback to come back. */
        generatingFeedback?: boolean;
        /** What went wrong generating feedback, if anything. */
        feedbackGenerateError?: string;
        feedbackGeneratePlansUrl?: string | null;
    }>(),
    {
        ai: undefined,
        topic: '',
        turns: () => [],
        aiLocked: false,
        lockTarget: () =>
            Promise.resolve({ sessionId: null, questionId: undefined }),
        generateFeedbackVisible: false,
        generateFeedbackDisabled: false,
        generatingFeedback: false,
        feedbackGenerateError: '',
        feedbackGeneratePlansUrl: null,
    },
);

const emit = defineEmits<{
    (event: 'update:questionHtml', value: string): void;
    (event: 'update:answerHtml', value: string): void;
    (event: 'update:feedbackHtml', value: string): void;
    (event: 'update:feedback', type: FeedbackType, value: FeedbackValue): void;
    (event: 'autofilled', values: FeedbackValues): void;
    (event: 'aiLock', locked: boolean): void;
    (event: 'generateFeedback'): void;
    (event: 'parseJson'): void;
    (event: 'remove'): void;
}>();

/** The AI marks words rather than markup, so the panel gets what the fields read as. */
const questionText = computed(() => richTextToText(props.questionHtml));
const answerText = computed(() => richTextToText(props.answerHtml));

/** Only a page that put this card in AI Mode may spend credits on it. */
const aiAsked = computed(() => props.ai !== undefined);

/** Parse from JSON follows Premium access and only fills a question with nothing in it. */
const canParseJson = computed(
    () =>
        inAiMode(props.ai) &&
        !questionHasContent({
            uid: props.uid,
            question_html: props.questionHtml,
            answer_html: props.answerHtml,
            feedback_html: props.feedbackHtml,
            feedback: props.feedback,
        }),
);

const liveBaseHtml = ref<string | null>(null);

/** The row of this box to focus, when the focus target points at this box. */
function focusEntryId(boxType: FeedbackType): string | null {
    const target = props.focusTarget;

    return target != null && target.boxType === boxType ? target.entryId : null;
}

/** The question on this card, whose words are read while they are visible. */
function questionTarget(): HTMLElement | null {
    return document.getElementById(`question-${props.uid}`);
}

/** The answer the learner hears back is the one on this card. */
function answerTarget(): HTMLElement | null {
    return document.getElementById(`answer-${props.uid}`);
}

/** The overall feedback on this card, read from the field the learner filled. */
function overallFeedbackTarget(): HTMLElement | null {
    return document.getElementById(`overall-feedback-${props.uid}`);
}

/** Spoken words join the answer; what the learner typed stays above them. */
function addSpokenWords(words: string): void {
    if (words.trim() === '') {
        return;
    }

    if (liveBaseHtml.value !== null) {
        emit(
            'update:answerHtml',
            appendSpokenAnswer(liveBaseHtml.value, words),
        );
        liveBaseHtml.value = null;

        return;
    }

    emit('update:answerHtml', appendSpokenAnswer(props.answerHtml, words));
}

function applyLiveTranscript(words: string): void {
    const text = words.trim();

    if (text === '') {
        return;
    }

    if (liveBaseHtml.value === null) {
        liveBaseHtml.value = props.answerHtml;
    }

    emit('update:answerHtml', appendSpokenAnswer(liveBaseHtml.value, text));
}
</script>

<template>
    <Card :id="`question-card-${props.uid}`">
        <CardHeader>
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <CardTitle class="text-base"
                        >Question {{ props.number }}</CardTitle
                    >

                    <Button
                        v-if="canParseJson"
                        type="button"
                        variant="outline"
                        size="icon-sm"
                        :aria-label="`Parse question ${props.number} from JSON`"
                        :title="`Parse question ${props.number} from JSON`"
                        data-parse-question-json
                        @click="emit('parseJson')"
                    >
                        <BracesIcon aria-hidden="true" />
                    </Button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <UnlockQuestionButton
                        v-if="props.aiLocked || props.ai !== undefined"
                        :id="`question-lock-${props.uid}`"
                        :locked="props.aiLocked"
                        :lock-target="props.lockTarget"
                        @lock="emit('aiLock', $event)"
                    />

                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`Remove question ${props.number}`"
                        @click="emit('remove')"
                    >
                        <Trash2Icon aria-hidden="true" />
                    </Button>
                </div>
            </div>
        </CardHeader>

        <CardContent class="space-y-4">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label
                        :for="`question-${props.uid}`"
                        class="text-sm font-medium"
                    >
                        Tutor's question
                    </label>

                    <SpeechPlayButton
                        label="Read the tutor's question aloud"
                        :target="questionTarget"
                    />
                </div>
                <RichTextEditor
                    :id="`question-${props.uid}`"
                    :model-value="props.questionHtml"
                    label="Tutor's question"
                    placeholder="Paste the tutor's question here…"
                    :locked="props.aiLocked"
                    @update:model-value="emit('update:questionHtml', $event)"
                />
                <p
                    v-if="props.questionError"
                    role="alert"
                    class="text-xs font-medium text-destructive"
                >
                    {{ props.questionError }}
                </p>
            </div>

            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label
                        :for="`answer-${props.uid}`"
                        class="text-sm font-medium"
                    >
                        My answer
                    </label>

                    <div class="flex flex-wrap items-center gap-2">
                        <SpeechPlayButton
                            label="Read my answer aloud"
                            :target="answerTarget"
                        />
                    </div>
                </div>
                <RichTextEditor
                    :id="`answer-${props.uid}`"
                    :model-value="props.answerHtml"
                    label="My answer"
                    placeholder="Paste your own answer…"
                    @update:model-value="emit('update:answerHtml', $event)"
                />
                <p
                    v-if="props.answerError"
                    role="alert"
                    class="text-xs font-medium text-destructive"
                >
                    {{ props.answerError }}
                </p>
                <p
                    v-if="props.feedbackGenerateError !== ''"
                    role="alert"
                    class="text-xs font-medium text-destructive"
                >
                    {{ props.feedbackGenerateError }}
                    <a
                        v-if="props.feedbackGeneratePlansUrl !== null"
                        :href="props.feedbackGeneratePlansUrl"
                        class="font-medium underline underline-offset-2"
                        >See plans</a
                    >
                </p>

                <div class="flex flex-wrap items-center justify-between">
                    <AnswerRecorder
                        :label="`Record an answer to question ${props.number}`"
                        :storage-key="`answer-recorder-${props.uid}`"
                        :can-transcribe="props.canTranscribe"
                        @transcript="addSpokenWords"
                        @transcript-live="applyLiveTranscript"
                    />

                    <Button
                        v-if="props.generateFeedbackVisible"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 md:min-h-9"
                        :disabled="
                            props.generateFeedbackDisabled ||
                            props.generatingFeedback
                        "
                        data-generate-feedback
                        @click="emit('generateFeedback')"
                    >
                        <LoaderCircleIcon
                            v-if="props.generatingFeedback"
                            class="animate-spin"
                            aria-hidden="true"
                        />
                        <SparklesIcon v-else aria-hidden="true" />
                        {{
                            props.generatingFeedback
                                ? 'Generating feedback…'
                                : 'Generate Feedback'
                        }}
                    </Button>
                </div>
            </div>

            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label
                        :for="`overall-feedback-${props.uid}`"
                        class="text-sm font-medium"
                    >
                        Overall feedback
                    </label>

                    <SpeechPlayButton
                        label="Read the overall feedback aloud"
                        :target="overallFeedbackTarget"
                    />
                </div>
                <RichTextEditor
                    :id="`overall-feedback-${props.uid}`"
                    :model-value="props.feedbackHtml"
                    label="Overall feedback"
                    placeholder="Add an overall remark about this answer…"
                    :locked="props.aiLocked"
                    @update:model-value="emit('update:feedbackHtml', $event)"
                />
                <p
                    v-if="props.feedbackError"
                    role="alert"
                    class="text-xs font-medium text-destructive"
                >
                    {{ props.feedbackError }}
                </p>
            </div>

            <div class="space-y-3">
                <AiFeedbackPanel
                    v-if="aiAsked"
                    :ai="props.ai"
                    :number="props.number"
                    :topic="props.topic"
                    :question-text="questionText"
                    :answer-text="answerText"
                    :turns="props.turns"
                    :locked="props.aiLocked"
                    :lock-target="props.lockTarget"
                    :unlock-control-id="`question-lock-${props.uid}`"
                    @filled="emit('autofilled', $event)"
                    @lock="emit('aiLock', $event)"
                />

                <FeedbackBox
                    v-for="box in feedbackBoxes"
                    :key="box.type"
                    :type="box.type"
                    :field-id="`feedback-${props.uid}-${box.type}`"
                    :question-number="props.number"
                    :model-value="props.feedback[box.type]"
                    :error="props.feedbackErrors?.[box.type]"
                    :focus-entry-id="focusEntryId(box.type)"
                    :locked="props.aiLocked"
                    @update:model-value="
                        emit('update:feedback', box.type, $event)
                    "
                />
            </div>
        </CardContent>
    </Card>
</template>
