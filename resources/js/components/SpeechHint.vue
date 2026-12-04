<script setup lang="ts">
import { XIcon, Volume2Icon } from '@lucide/vue';
import SpeechUnavailableNote from '@/components/SpeechUnavailableNote.vue';
import { Button } from '@/components/ui/button';
import { useSpeechAvailability } from '@/composables/useSpeechAvailability';
import { useSpeechHint } from '@/lib/speech/hint';

/**
 * The brief first-use hint for read-aloud, shown once per browser.
 *
 * It explains the play buttons without starting any audio, and can be
 * dismissed. When read-aloud cannot work here, the same place says why in
 * plain words instead. A page with nothing to read shows neither, so the hint
 * never promises a control that is not there.
 */
withDefaults(
    defineProps<{
        /** Whether this page currently shows any saved text worth reading. */
        hasContent?: boolean;
    }>(),
    { hasContent: true },
);

const { available, fallbackNotice, reason, settled } = useSpeechAvailability();
const { seen, dismiss } = useSpeechHint();
</script>

<template>
    <div v-if="hasContent">
        <SpeechUnavailableNote v-if="settled && !available" :reason="reason" />

        <template v-else-if="available">
            <SpeechUnavailableNote
                v-if="fallbackNotice"
                :reason="fallbackNotice"
                class="mb-2"
            />

            <div
                v-if="!seen"
                class="flex items-start gap-3 rounded-lg border border-primary/20 bg-primary/5 px-3 py-2.5 text-sm"
            >
                <Volume2Icon
                    class="mt-0.5 size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <p class="flex-1 text-muted-foreground">
                    Press a play button to hear saved text read aloud. The word
                    being spoken is highlighted as it goes.
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-xs"
                    class="min-h-11 min-w-11 md:min-h-6 md:min-w-6"
                    aria-label="Dismiss the read-aloud hint"
                    @click="dismiss"
                >
                    <XIcon aria-hidden="true" />
                </Button>
            </div>
        </template>
    </div>
</template>
