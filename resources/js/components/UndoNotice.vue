<script setup lang="ts">
import { Button } from '@/components/ui/button';

/**
 * The "… Undo" / "Redo" line shown after a paste, removal, or undo. The message
 * itself is announced by the live region the parent keeps mounted; this only
 * shows the words and the buttons that put things back or reapply them.
 */
const props = defineProps<{
    message: string;
    /** Accessible name for the undo button, so it says what it undoes. */
    undoLabel?: string;
    /** Accessible name for the redo button, so it says what it reapplies. */
    redoLabel?: string;
}>();

const emit = defineEmits<{
    (event: 'undo'): void;
    (event: 'redo'): void;
}>();
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-muted/40 px-2.5 py-1.5 text-xs text-muted-foreground"
    >
        <span>{{ props.message }}</span>
        <Button
            type="button"
            variant="ghost"
            size="sm"
            class="h-8"
            :aria-label="props.undoLabel ?? 'Undo'"
            @click="emit('undo')"
        >
            Undo
        </Button>
        <Button
            v-if="props.redoLabel"
            type="button"
            variant="ghost"
            size="sm"
            class="h-8"
            :aria-label="props.redoLabel"
            @click="emit('redo')"
        >
            Redo
        </Button>
    </div>
</template>
