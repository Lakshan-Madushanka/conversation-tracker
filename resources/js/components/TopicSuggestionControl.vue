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
 * Only a learner in AI Mode sees this. Unconfigured features stay visible but
 * disabled, so their availability is clear without offering a call that cannot run.
 * An exhausted balance links to plans instead of a dead button.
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
            <SparklesIcon aria-hidden="true" class="text-primary" />
            Suggest a topic
        </Button>

        <Button
            v-else-if="offer === 'unavailable'"
            type="button"
            variant="outline"
            size="sm"
            class="min-h-11 md:min-h-9"
            disabled
        >
            <SparklesIcon aria-hidden="true" />
            Suggest a topic
        </Button>

        <a
            v-else-if="offer === 'out_of_credits'"
            :href="props.ai?.plans_url ?? '#'"
            class="inline-flex min-h-11 items-center text-sm font-medium underline underline-offset-2 md:min-h-9"
        >
            You are out of AI credits — see plans
        </a>

        <p
            v-if="offer === 'unavailable'"
            class="mt-2 text-xs text-muted-foreground"
        >
            Ask an administrator to configure this AI feature.
        </p>

        <TopicSuggestDialog
            v-if="offer === 'available'"
            v-model:open="open"
            :topic="props.modelValue"
            @choose="emit('update:modelValue', $event)"
        />
    </div>
</template>
