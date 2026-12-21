<script setup lang="ts">
import type { Component } from 'vue';
import { computed } from 'vue';
import {
    InfoIcon,
    Loader2Icon,
    OctagonAlertIcon,
    TriangleAlertIcon,
} from '@lucide/vue';
import { cn } from 'cn';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogMedia,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import type { ButtonVariants } from '@/components/ui/button';

export type ConfirmDialogVariant =
    | 'destructive'
    | 'warning'
    | 'info'
    | 'default';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        description?: string;
        confirmLabel?: string;
        cancelLabel?: string;
        variant?: ConfirmDialogVariant;
        pending?: boolean;
        disabled?: boolean;
        confirmIcon?: Component;
    }>(),
    {
        description: '',
        confirmLabel: 'Confirm',
        cancelLabel: 'Cancel',
        variant: 'destructive',
        pending: false,
        disabled: false,
    },
);

const emit = defineEmits<{
    (event: 'update:open', value: boolean): void;
    (event: 'confirm'): void;
    (event: 'cancel'): void;
}>();

const mediaClasses: Record<ConfirmDialogVariant, string> = {
    destructive:
        'border border-destructive-border bg-destructive-muted text-destructive',
    warning:
        'border border-warning-border bg-warning-muted text-warning-foreground',
    info: 'border border-info-border bg-info-muted text-info-foreground',
    default: 'border border-border bg-muted text-foreground',
};

const defaultIcons: Record<ConfirmDialogVariant, Component> = {
    destructive: OctagonAlertIcon,
    warning: TriangleAlertIcon,
    info: InfoIcon,
    default: InfoIcon,
};

const buttonVariant = computed<ButtonVariants['variant']>(() => {
    switch (props.variant) {
        case 'destructive':
            return 'destructive';
        case 'warning':
            return 'warning';
        case 'info':
            return 'info';
        default:
            return 'default';
    }
});

const icon = computed(() => props.confirmIcon ?? defaultIcons[props.variant]);

function handleCancel(): void {
    emit('cancel');
    emit('update:open', false);
}

function handleConfirm(): void {
    if (props.pending || props.disabled) {
        return;
    }

    emit('confirm');
}
</script>

<template>
    <AlertDialog
        :open="props.open"
        @update:open="emit('update:open', $event === true)"
    >
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogMedia :class="cn(mediaClasses[props.variant])">
                    <component :is="icon" aria-hidden="true" />
                </AlertDialogMedia>
                <AlertDialogTitle>
                    {{ props.title }}
                </AlertDialogTitle>
                <AlertDialogDescription
                    v-if="props.description || $slots.default"
                >
                    <p v-if="props.description">{{ props.description }}</p>
                    <slot />
                </AlertDialogDescription>
            </AlertDialogHeader>

            <AlertDialogFooter>
                <AlertDialogCancel
                    data-autofocus
                    class="min-h-11 md:min-h-8"
                    :disabled="props.pending"
                    @click="handleCancel"
                >
                    {{ props.cancelLabel }}
                </AlertDialogCancel>
                <AlertDialogAction
                    :variant="buttonVariant"
                    class="min-h-11 md:min-h-8"
                    :disabled="props.pending || props.disabled"
                    @click="handleConfirm"
                >
                    <Loader2Icon
                        v-if="props.pending"
                        class="animate-spin"
                        aria-hidden="true"
                    />
                    <component
                        v-else-if="props.confirmIcon"
                        :is="props.confirmIcon"
                        aria-hidden="true"
                    />
                    {{ props.confirmLabel }}
                </AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
