<script setup lang="ts">
import { ref, watch } from 'vue';
import { CheckIcon, CopyIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/**
 * The one place a fresh set of recovery codes is shown.
 *
 * The codes exist in plaintext for this page alone, so leaving the dialog is a
 * deliberate act: Escape, a click outside and the usual close cross are all
 * refused, and only the acknowledgement button closes it. Copying goes through
 * the clipboard when the browser allows it and says so plainly when it does not.
 */
const props = defineProps<{
    /** Whether the codes are on screen. */
    open: boolean;
    /** The plaintext codes, in the order they were issued. */
    codes: string[];
}>();

const emit = defineEmits<{
    (event: 'update:open', value: boolean): void;
}>();

const copied = ref(false);

watch(
    () => props.open,
    (open: boolean) => {
        if (!open) {
            copied.value = false;
        }
    },
);

async function copyCodes(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.codes.join('\n'));
        copied.value = true;
        toast.success('Recovery codes copied. Save them somewhere safe.');
    } catch {
        toast.error(
            'Your browser blocked the copy. Select the codes and copy them yourself.',
        );
    }
}
</script>

<template>
    <Dialog
        :open="props.open"
        @update:open="emit('update:open', Boolean($event))"
    >
        <DialogContent
            class="sm:max-w-md"
            :show-close-button="false"
            @escape-key-down.prevent
            @interact-outside.prevent
        >
            <DialogHeader>
                <DialogTitle>Save your recovery codes</DialogTitle>
                <DialogDescription>
                    Each code lets you sign in once if you lose your
                    authenticator app. These codes stay on this page only, so
                    copy them or write them down before you leave.
                </DialogDescription>
            </DialogHeader>

            <ul
                class="grid max-h-64 grid-cols-1 gap-1.5 overflow-y-auto rounded-lg border bg-muted/40 p-3 font-mono text-sm sm:grid-cols-2"
                aria-label="Recovery codes"
            >
                <li
                    v-for="code in props.codes"
                    :key="code"
                    :data-recovery-code="code"
                    class="break-words"
                >
                    {{ code }}
                </li>
            </ul>

            <DialogFooter class="gap-2 sm:justify-between">
                <Button type="button" variant="outline" @click="copyCodes">
                    <CheckIcon v-if="copied" aria-hidden="true" />
                    <CopyIcon v-else aria-hidden="true" />
                    {{ copied ? 'Copied' : 'Copy codes' }}
                </Button>
                <DialogClose as-child>
                    <Button type="button">I’ve saved my codes</Button>
                </DialogClose>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
