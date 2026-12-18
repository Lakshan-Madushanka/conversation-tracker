<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { LoaderCircleIcon, SparklesIcon } from '@lucide/vue';
import AvatarNarrator from '@/components/AvatarNarrator.vue';
import { Button } from '@/components/ui/button';
import { AiModeError, aiOffer, nextRolePlayQuestion } from '@/lib/ai-mode';
import type { AiModeConfig } from '@/types';

/**
 * The role-play turn: the tutor asks, the avatar says it, the learner answers below.
 *
 * The button is only live once a topic is filled, because a question generated from
 * nothing is a question the learner has to decode later. The earlier questions travel
 * with each call so the tutor does not ask the same thing twice, and the answer becomes
 * a normal question card: the role-play surface disappears but the words stay in the
 * session the learner keeps.
 */
const props = defineProps<{
    ai?: AiModeConfig;
    topic: string;
    /** The questions already in this session, so the next one differs. */
    asked: string[];
}>();

const emit = defineEmits<{
    (event: 'question', value: string): void;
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

async function ask(): Promise<void> {
    if (offer.value !== 'available' || !hasTopic.value || asking.value) {
        return;
    }

    asking.value = true;
    refusal.value = '';
    refusalPlansUrl.value = null;
    cost.value = '';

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
        narrator.value?.play();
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
    <div
        v-if="offer !== 'hidden'"
        class="rounded-lg border bg-muted/20 p-3 sm:p-4"
    >
        <div class="flex flex-wrap items-center gap-2">
            <p class="text-sm font-medium">AI role-play</p>

            <a
                v-if="offer === 'out_of_credits'"
                :href="props.ai?.plans_url ?? '#'"
                class="ml-auto text-sm font-medium underline underline-offset-2"
            >
                You are out of AI credits — see plans
            </a>

            <Button
                v-else
                type="button"
                variant="outline"
                size="sm"
                class="ml-auto min-h-11 md:min-h-9"
                :disabled="offer !== 'available' || !hasTopic || asking"
                data-role-play-ask
                @click="ask"
            >
                <LoaderCircleIcon
                    v-if="asking"
                    class="animate-spin"
                    aria-hidden="true"
                />
                <SparklesIcon v-else aria-hidden="true" />
                {{ askedOne ? 'Ask another question' : 'Ask a question' }}
            </Button>
        </div>

        <p
            v-if="offer === 'available' && !hasTopic"
            class="mt-2 text-xs text-muted-foreground"
        >
            Add a topic first — the tutor writes the question from it.
        </p>

        <p
            v-if="offer === 'unavailable'"
            class="mt-2 text-xs text-muted-foreground"
        >
            Ask an administrator to configure this AI feature.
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

        <div v-if="askedOne" class="mt-3 space-y-2">
            <p class="text-xs text-muted-foreground">
                You are talking with {{ role }}.
            </p>

            <AvatarNarrator
                ref="narrator"
                :text="question"
                label="the tutor’s question"
            />

            <p v-if="cost !== ''" class="text-xs text-muted-foreground">
                {{ cost }}
            </p>
        </div>
    </div>
</template>
