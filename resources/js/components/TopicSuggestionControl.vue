<script setup lang="ts">
import { computed, ref } from 'vue';
import { SparklesIcon } from '@lucide/vue';
import TopicSuggestDialog from '@/components/TopicSuggestDialog.vue';
import { Button } from '@/components/ui/button';
import { aiOffer } from '@/lib/ai-mode';
import type { AiModeConfig } from '@/types';

/**
 * The AI entry point beside the topic field.
 *
 * Only the readiness the page was rendered with decides whether this appears at
 * all, so a learner without Premium is offered nothing to click. An exhausted
 * balance is the one refusal shown as a link rather than a button: the next step
 * belongs to the learner, and a dead button invites them to press it again.
 */
const props = defineProps<{
    ai?: AiModeConfig;
    modelValue: string;
}>();

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

const open = ref(false);

const offer = computed(() => aiOffer(props.ai, 'topic_suggestion'));
</script>

<template>
    <div v-if="offer !== 'hidden'" class="pt-1">
        <Button
            v-if="offer === 'available'"
            type="button"
            variant="outline"
            size="sm"
            class="min-h-11 md:min-h-9"
            @click="open = true"
        >
            <SparklesIcon aria-hidden="true" />
            Suggest a topic
        </Button>

        <a
            v-else
            :href="props.ai?.plans_url ?? '#'"
            class="inline-flex min-h-11 items-center text-sm font-medium underline underline-offset-2 md:min-h-9"
        >
            You are out of AI credits — see plans
        </a>

        <TopicSuggestDialog
            v-if="offer === 'available'"
            v-model:open="open"
            :topic="props.modelValue"
            @choose="emit('update:modelValue', $event)"
        />
    </div>
</template>
