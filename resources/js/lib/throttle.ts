import type { ComputedRef, Ref } from 'vue';
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** The retry window a throttled response flashes into the next page. */
export type ThrottlePayload = {
    seconds: number;
    field: string | null;
    message: string;
};

type Countdown = {
    remaining: Ref<number>;
    stop: () => void;
};

/**
 * A small, self-stopping second counter.
 *
 * It is exported on its own so the ticking can be tested without a page or a
 * component. The server is always the authority; this only makes the wait
 * visible and re-enables the form at zero.
 */
export function createCountdown(seconds: number): Countdown {
    const remaining = ref(Math.max(0, Math.floor(seconds)));

    let timer: ReturnType<typeof setInterval> | null = null;

    const stop = (): void => {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    };

    if (remaining.value > 0 && typeof window !== 'undefined') {
        timer = setInterval(() => {
            remaining.value = Math.max(0, remaining.value - 1);

            if (remaining.value === 0) {
                stop();
            }
        }, 1000);
    }

    return { remaining, stop };
}

/**
 * The same countdown, driven by the `throttle` shared prop. A fresh 429 lands
 * on a freshly rendered page, so the prop is the only state it needs.
 */
export function useThrottleCountdown() {
    const page = usePage();

    const payload = computed<ThrottlePayload | null>(
        () => (page.props.throttle as ThrottlePayload | null) ?? null,
    );

    const countdown = shallowRef<Countdown | null>(null);

    const start = (seconds: number): void => {
        countdown.value?.stop();
        countdown.value = createCountdown(seconds);
    };

    const clear = (): void => {
        countdown.value?.stop();
        countdown.value = null;
    };

    watch(
        payload,
        (value) => {
            if (value !== null && Number.isFinite(value.seconds)) {
                start(value.seconds);

                return;
            }

            clear();
        },
        { immediate: true },
    );

    onBeforeUnmount(clear);

    const remaining = computed(() => countdown.value?.remaining.value ?? 0);

    /**
     * Whether a still-ticking limit is the one that parked this field, so a
     * screen with more than one form only holds the form the learner used.
     */
    const appliesTo = (field: string): boolean =>
        remaining.value > 0 && payload.value?.field === field;

    return {
        payload,
        remaining,
        active: computed(() => remaining.value > 0),
        field: computed(() => payload.value?.field ?? null),
        message: computed(() => payload.value?.message ?? ''),
        label: computed(() =>
            remaining.value > 0 ? `Try again in ${remaining.value}s` : '',
        ),
        appliesTo,
    };
}

/**
 * A form's own errors with any shared page error layered underneath.
 *
 * A 429 redirect is followed with a fresh visit, so the message lives in the
 * shared `errors` prop rather than the form the learner just submitted. The
 * form's own errors win when both name the same field.
 */
export function useMergedFormErrors(form: {
    errors: Record<string, string | undefined>;
}): ComputedRef<Record<string, string>> {
    const page = usePage();

    return computed(() => {
        const merged: Record<string, string> = {};

        for (const [field, message] of Object.entries(
            page.props.errors ?? {},
        )) {
            if (typeof message === 'string' && message !== '') {
                merged[field] = message;
            }
        }

        for (const [field, message] of Object.entries(form.errors)) {
            if (typeof message === 'string' && message !== '') {
                merged[field] = message;
            }
        }

        return merged;
    });
}
