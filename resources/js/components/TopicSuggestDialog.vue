<script setup lang="ts">
import { ref, watch } from 'vue';
import { RefreshCwIcon, SparklesIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { AiModeError, suggestTopics } from '@/lib/ai-mode';

/**
 * The topic popup that asks AI Mode for a few places to start.
 *
 * What the learner writes is only a hint about what they want to practise, and it
 * is never required: a blank box falls back to the topic already typed, and both
 * blank asks for a plain idea. How many topics come back is the admin's setting and
 * the server's call to make, so nothing here promises a number.
 *
 * Choosing a topic hands the words back and closes; the field is filled and the
 * credit cost is stated where the learner saw it. A refusal is the server's own
 * sentence, and an exhausted balance points at the plans instead of going quiet.
 */
const props = defineProps<{
    open: boolean;
    /** The topic already typed, so a blank ask still means this session. */
    topic: string;
}>();

const emit = defineEmits<{
    (event: 'update:open', open: boolean): void;
    (event: 'choose', topic: string): void;
}>();

const description = ref('');
const topics = ref<string[]>([]);
const asking = ref(false);
const refusal = ref('');
const refusalPlansUrl = ref<string | null>(null);
const cost = ref('');

/** Every opening asks afresh: a stale list is not a choice the learner made. */
watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        topics.value = [];
        refusal.value = '';
        refusalPlansUrl.value = null;
        cost.value = '';
    },
);

async function ask(): Promise<void> {
    if (asking.value) {
        return;
    }

    asking.value = true;
    refusal.value = '';
    refusalPlansUrl.value = null;

    try {
        const answer = await suggestTopics(
            description.value.trim() || props.topic.trim() || null,
        );

        topics.value = answer.topics;
        cost.value = `${answer.credits_used} credits used · ${answer.balance} left`;

        if (answer.topics.length === 0) {
            refusal.value =
                'AI Mode had no new topic this time. Try a different description.';
        }
    } catch (error) {
        topics.value = [];

        if (error instanceof AiModeError) {
            refusal.value = error.message;
            refusalPlansUrl.value = error.plansUrl;
        } else {
            refusal.value =
                'AI Mode is not answering right now. Please try again in a moment.';
        }
    } finally {
        asking.value = false;
    }
}

function choose(suggested: string): void {
    emit('choose', suggested);
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Suggest a topic</DialogTitle>
                <DialogDescription>
                    Say what you want to practise, or leave this blank for a
                    general idea. AI Mode answers with topics you can start
                    from.
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-4">
                <div class="grid gap-2">
                    <Label
                        for="topic-ai-description"
                        class="text-sm font-medium"
                    >
                        What would you like to practise? (optional)
                    </Label>
                    <Textarea
                        id="topic-ai-description"
                        v-model="description"
                        rows="3"
                        maxlength="600"
                        placeholder="Small talk with colleagues over coffee"
                    />
                </div>

                <Button
                    id="topic-ai-ask"
                    type="button"
                    class="min-h-11 md:min-h-9"
                    :disabled="asking"
                    @click="ask"
                >
                    <SparklesIcon v-if="!asking" aria-hidden="true" />
                    <RefreshCwIcon
                        v-else
                        aria-hidden="true"
                        class="animate-spin"
                    />
                    {{
                        asking
                            ? 'Asking…'
                            : topics.length
                              ? 'Ask again'
                              : 'Ask AI Mode'
                    }}
                </Button>

                <p
                    v-if="refusal !== ''"
                    role="alert"
                    class="text-sm font-medium text-destructive"
                >
                    {{ refusal }}
                    <a
                        v-if="refusalPlansUrl !== null"
                        :href="refusalPlansUrl"
                        class="underline underline-offset-2"
                    >
                        See plans
                    </a>
                </p>

                <div v-if="topics.length" class="grid gap-2">
                    <p class="text-xs font-medium text-muted-foreground">
                        Choose one to fill the topic
                    </p>
                    <Button
                        v-for="suggested in topics"
                        :key="suggested"
                        type="button"
                        variant="outline"
                        class="min-h-11 justify-start text-left md:min-h-9"
                        @click="choose(suggested)"
                    >
                        {{ suggested }}
                    </Button>
                    <p v-if="cost !== ''" class="text-xs text-muted-foreground">
                        {{ cost }}
                    </p>
                </div>
            </div>

            <DialogClose as-child>
                <Button
                    type="button"
                    variant="ghost"
                    class="min-h-11 w-full md:min-h-9"
                >
                    Close
                </Button>
            </DialogClose>
        </DialogContent>
    </Dialog>
</template>
