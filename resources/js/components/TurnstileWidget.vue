<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface TurnstileOptions {
    sitekey: string;
    theme?: 'light' | 'dark' | 'auto';
    callback?: (token: string) => void;
    'expired-callback'?: () => void;
    'error-callback'?: () => void;
}

interface TurnstileApi {
    render: (element: HTMLElement, options: TurnstileOptions) => string;
    remove: (id: string) => void;
    reset: (id?: string) => void;
}

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

const props = defineProps<{
    siteKey: string;
}>();

const emit = defineEmits<{
    (event: 'update:token', token: string | null): void;
}>();

const container = ref<HTMLDivElement | null>(null);
const widgetId = ref<string | null>(null);

function loadScript(): Promise<void> {
    if (window.turnstile) {
        return Promise.resolve();
    }

    const existing = document.querySelector<HTMLScriptElement>(
        'script[data-turnstile]',
    );

    if (existing) {
        return new Promise((resolve) => {
            existing.addEventListener('load', () => resolve(), { once: true });
        });
    }

    return new Promise((resolve, reject) => {
        const script = document.createElement('script');

        script.src =
            'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
        script.defer = true;
        script.dataset.turnstile = 'true';
        script.addEventListener('load', () => resolve(), { once: true });
        script.addEventListener(
            'error',
            () => reject(new Error('Turnstile could not load')),
            { once: true },
        );

        document.head.appendChild(script);
    });
}

function reset(): void {
    emit('update:token', null);

    if (widgetId.value !== null && window.turnstile) {
        window.turnstile.reset(widgetId.value);
    }
}

onMounted(async () => {
    try {
        await loadScript();
    } catch {
        emit('update:token', null);

        return;
    }

    if (!container.value || !window.turnstile) {
        return;
    }

    widgetId.value = window.turnstile.render(container.value, {
        sitekey: props.siteKey,
        theme: document.documentElement.classList.contains('dark')
            ? 'dark'
            : 'light',
        callback: (token: string) => emit('update:token', token),
        'expired-callback': reset,
        'error-callback': reset,
    });
});

onBeforeUnmount(() => {
    if (widgetId.value !== null && window.turnstile) {
        window.turnstile.remove(widgetId.value);
    }
});

defineExpose({ reset });
</script>

<template>
    <div
        ref="container"
        class="flex min-h-[65px] w-full justify-center overflow-hidden"
    />
</template>
