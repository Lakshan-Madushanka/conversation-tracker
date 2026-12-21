<script setup lang="ts">
import type { Component } from 'vue';
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import {
    CircleCheckIcon,
    CircleXIcon,
    InfoIcon,
    TriangleAlertIcon,
    XIcon,
} from '@lucide/vue';
import { cn } from 'cn';
import {
    Alert,
    AlertAction,
    AlertDescription,
    AlertTitle,
} from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { relativeTime } from '@/lib/format';
import type { BillingNotification, NotificationVariant } from '@/types';

/**
 * One billing notice, styled by the severity the event decided.
 *
 * The same component serves the pinned alerts, the inbox rows and the bell
 * preview, so a notice reads the same in each — and the same as the email.
 * Colour is never the only cue: the severity is named in words for a screen
 * reader, an unread notice is labelled "New", and a read one drops the tint.
 *
 * Marking a notice read is the parent's job because the parent owns the request;
 * this says only which notice was acted on and where the learner wanted to go.
 */
const props = withDefaults(
    defineProps<{
        notification: BillingNotification;
        /** A tighter row for the bell preview, with the detail lines folded away. */
        compact?: boolean;
        /** Offer a dismiss control, which the pinned alerts and inbox rows need. */
        dismissible?: boolean;
    }>(),
    {
        compact: false,
        dismissible: false,
    },
);

const emit = defineEmits<{
    read: [id: string];
    dismiss: [id: string];
}>();

const variantIcons: Record<NotificationVariant, Component> = {
    success: CircleCheckIcon,
    warning: TriangleAlertIcon,
    error: CircleXIcon,
};

const icon = computed(
    () => variantIcons[props.notification.variant] ?? InfoIcon,
);

/** A read notice keeps its structure but gives up the severity tint. */
const alertVariant = computed(() =>
    props.notification.read ? 'default' : props.notification.variant,
);

const timeLabel = computed(() => {
    const createdAt = props.notification.created_at;

    return createdAt === null ? '' : relativeTime(createdAt);
});

/** The opening line, which is the whole notice once a row is folded. */
const summary = computed(() => props.notification.lines[0] ?? '');

function followAction(): void {
    emit('read', props.notification.id);
    router.visit(props.notification.action.url);
}
</script>

<template>
    <Alert
        :variant="alertVariant"
        :class="
            cn(
                'items-start shadow-xs',
                compact ? 'gap-x-2.5 px-3 py-2.5 text-xs' : 'px-4 py-3.5',
            )
        "
    >
        <component
            :is="icon"
            :class="cn('mt-0.5', compact ? 'size-4' : 'size-5')"
            aria-hidden="true"
        />

        <div class="grid min-w-0 gap-1">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                <span class="sr-only">{{ notification.variant_label }}:</span>
                <AlertTitle
                    :class="
                        compact
                            ? 'text-sm leading-tight'
                            : 'text-[0.95rem] leading-tight font-semibold'
                    "
                >
                    {{ notification.title }}
                </AlertTitle>
                <span
                    v-if="!notification.read"
                    class="rounded-full border border-current/20 bg-current/10 px-1.5 py-0.5 text-[0.625rem] leading-none font-semibold tracking-wide uppercase"
                >
                    New
                </span>
            </div>

            <AlertDescription>
                <p v-if="compact">{{ summary }}</p>
                <ul v-else class="space-y-1">
                    <li v-for="line in notification.lines" :key="line">
                        {{ line }}
                    </li>
                </ul>
            </AlertDescription>

            <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                <a
                    :href="notification.action.url"
                    class="w-fit text-sm font-medium underline underline-offset-3 transition-opacity hover:opacity-80"
                    @click.prevent="followAction"
                >
                    {{ notification.action.label }}
                </a>
                <time
                    v-if="timeLabel !== ''"
                    :datetime="notification.created_at ?? undefined"
                    class="text-xs text-muted-foreground"
                >
                    {{ timeLabel }}
                </time>
            </div>
        </div>

        <AlertAction v-if="dismissible">
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                class="text-current opacity-70 hover:bg-current/10 hover:text-current hover:opacity-100"
                aria-label="Dismiss this alert"
                title="Dismiss this alert"
                @click="emit('dismiss', notification.id)"
            >
                <XIcon aria-hidden="true" />
            </Button>
        </AlertAction>
    </Alert>
</template>
