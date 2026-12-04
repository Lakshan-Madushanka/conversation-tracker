<script setup lang="ts">
import { computed, ref } from 'vue';
import { CheckIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useVoicePreference } from '@/composables/useVoicePreference';
import { SPEECH_RATES, speechRateLabel } from '@/lib/speech/rates';

/**
 * The compact reading-speed choice beside a play button.
 *
 * Opening it never starts playback. It edits the same global speed the
 * Settings screen uses, so every play button and the Settings choice agree.
 * The current speed is written on the trigger, and the popup closes on Escape,
 * an outside click, or after a choice without moving the page.
 */
const props = withDefaults(
    defineProps<{
        variant?:
            | 'default'
            | 'outline'
            | 'secondary'
            | 'ghost'
            | 'destructive'
            | 'link';
    }>(),
    {
        variant: 'ghost',
    },
);

const { rate, setRate } = useVoicePreference();

const open = ref(false);

const currentLabel = computed(() => speechRateLabel(rate.value));

function choose(next: number): void {
    setRate(next);
    open.value = false;
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                type="button"
                :variant="props.variant"
                size="xs"
                class="min-h-11 min-w-11 justify-center text-muted-foreground tabular-nums md:min-h-6"
                :aria-label="`Reading speed: ${currentLabel}`"
                :title="`Reading speed: ${currentLabel}`"
            >
                {{ currentLabel }}
            </Button>
        </PopoverTrigger>

        <PopoverContent align="start" class="w-44 p-1.5">
            <p
                class="px-2 pt-1 pb-0.5 text-xs font-medium text-muted-foreground"
            >
                Reading speed
            </p>
            <div
                role="group"
                aria-label="Reading speed"
                class="flex flex-col gap-0.5"
            >
                <Button
                    v-for="option in SPEECH_RATES"
                    :key="option"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="w-full justify-between"
                    :aria-pressed="rate === option"
                    @click="choose(option)"
                >
                    <span>{{ speechRateLabel(option) }}</span>
                    <CheckIcon
                        v-if="rate === option"
                        class="size-4"
                        aria-hidden="true"
                    />
                </Button>
            </div>
            <p class="px-2 pb-1 text-[11px] text-muted-foreground">
                Applies to spoken text, not your own recording.
            </p>
        </PopoverContent>
    </Popover>
</template>
