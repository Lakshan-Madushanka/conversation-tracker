<script setup lang="ts">
import { ref } from 'vue';
import { LoaderCircleIcon, LockIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { lockQuestion, unlockQuestion } from '@/lib/ai-mode';
import type { AiLockTarget } from '@/types';

/**
 * The lock control for a question the AI wrote.
 *
 * Locked, the way back in goes through a warning first and the server
 * releases the saved lock before the fields open for editing again. Unlocked,
 * the same control lets the learner lock the question again.
 */
const props = withDefaults(
    defineProps<{
        /** Whether the question is currently locked against editing. */
        locked?: boolean;
        /** Saves the card and reports where it lives on the server. */
        lockTarget: () => Promise<AiLockTarget>;
        /** Stable id for hash links that should move focus to this control. */
        id?: string;
    }>(),
    { locked: false, id: undefined },
);

const emit = defineEmits<{
    (event: 'lock', locked: boolean): void;
}>();

const warningOpen = ref(false);
const pending = ref(false);

function askUnlock(): void {
    warningOpen.value = true;
}

async function unlock(): Promise<void> {
    if (pending.value) {
        return;
    }

    pending.value = true;

    try {
        const target = await props.lockTarget();

        if (target.sessionId !== null && target.questionId !== undefined) {
            await unlockQuestion(target.sessionId, target.questionId);
        }

        emit('lock', false);
        warningOpen.value = false;
    } catch {
        toast.error('The question could not be unlocked. Please try again.');
    } finally {
        pending.value = false;
    }
}

async function lock(): Promise<void> {
    if (pending.value) {
        return;
    }

    pending.value = true;

    try {
        const target = await props.lockTarget();

        if (target.sessionId !== null && target.questionId !== undefined) {
            await lockQuestion(target.sessionId, target.questionId);
        }

        emit('lock', true);
    } catch {
        toast.error('The question could not be locked. Please try again.');
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <span class="inline-flex">
        <TooltipProvider>
            <Tooltip v-if="!props.locked">
                <TooltipTrigger as-child>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 md:min-h-9"
                        :disabled="pending"
                        data-question-lock
                        @click="lock"
                    >
                        <LoaderCircleIcon
                            v-if="pending"
                            class="animate-spin"
                            aria-hidden="true"
                        />
                        <LockIcon v-else aria-hidden="true" />
                        {{ pending ? 'Locking…' : 'Lock' }}
                    </Button>
                </TooltipTrigger>
                <TooltipContent side="bottom">
                    Lock this question to protect the question and feedback from
                    edits
                </TooltipContent>
            </Tooltip>

            <Tooltip v-else>
                <TooltipTrigger as-child>
                    <Button
                        :id="props.id"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 md:min-h-9"
                        :disabled="pending"
                        data-question-unlock
                        @click="askUnlock"
                    >
                        <LockIcon aria-hidden="true" />
                        Unlock to edit
                    </Button>
                </TooltipTrigger>
                <TooltipContent side="bottom">
                    Unlock this question to edit the question and feedback
                </TooltipContent>
            </Tooltip>
        </TooltipProvider>

        <ConfirmDialog
            v-model:open="warningOpen"
            variant="warning"
            title="Unlock this question?"
            description="Unlocking lets you change the question and feedback the AI wrote for this question. Your edits are saved as your own words."
            confirm-label="Unlock this question"
            cancel-label="Keep it locked"
            :pending="pending"
            @confirm="unlock"
        />
    </span>
</template>
