import { defineComponent, reactive } from 'vue';
import { mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

const inertia = vi.hoisted(() => ({
    props: {} as Record<string, unknown>,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: inertia.props }),
}));

import {
    createCountdown,
    useMergedFormErrors,
    useThrottleCountdown,
} from '@/lib/throttle';

type ThrottleApi = ReturnType<typeof useThrottleCountdown>;

let mounted: ReturnType<typeof mount> | undefined;

function mountApi<T>(setup: () => T): { api: T; stop: () => void } {
    let captured: T | undefined;

    const component = defineComponent({
        setup() {
            captured = setup();

            return () => null;
        },
    });

    mounted = mount(component);

    if (captured === undefined) {
        throw new Error('The composable did not run during setup.');
    }

    return {
        api: captured,
        stop: () => mounted?.unmount(),
    };
}

function mountThrottle(): ThrottleApi {
    return mountApi(useThrottleCountdown).api;
}

beforeEach(() => {
    inertia.props = reactive({});
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    vi.useRealTimers();
});

describe('createCountdown', () => {
    it('ticks down to zero and stops instead of going negative', () => {
        vi.useFakeTimers();

        const countdown = createCountdown(3);

        expect(countdown.remaining.value).toBe(3);

        vi.advanceTimersByTime(1000);
        expect(countdown.remaining.value).toBe(2);

        vi.advanceTimersByTime(2000);
        expect(countdown.remaining.value).toBe(0);

        vi.advanceTimersByTime(5000);
        expect(countdown.remaining.value).toBe(0);

        countdown.stop();
    });

    it('never starts below zero', () => {
        const countdown = createCountdown(-5);

        expect(countdown.remaining.value).toBe(0);

        countdown.stop();
    });
});

describe('useThrottleCountdown', () => {
    it('is quiet when nothing was throttled', () => {
        const throttle = mountThrottle();

        expect(throttle.active.value).toBe(false);
        expect(throttle.label.value).toBe('');
        expect(throttle.appliesTo('email')).toBe(false);
    });

    it('counts the window the server enforced and names the field', () => {
        vi.useFakeTimers();

        inertia.props = reactive({
            throttle: {
                seconds: 2,
                field: 'email',
                message: 'Too many attempts. Try again in 2 seconds.',
            },
        });

        const throttle = mountThrottle();

        expect(throttle.active.value).toBe(true);
        expect(throttle.label.value).toBe('Try again in 2s');
        expect(throttle.field.value).toBe('email');
        expect(throttle.appliesTo('email')).toBe(true);
        expect(throttle.appliesTo('password')).toBe(false);

        vi.advanceTimersByTime(2000);

        expect(throttle.active.value).toBe(false);
        expect(throttle.label.value).toBe('');
    });
});

describe('useMergedFormErrors', () => {
    it('lays a shared page error underneath the form errors', () => {
        inertia.props = reactive({
            errors: { email: 'Use another address.' },
        });

        const form = { errors: { password: 'Too short.' } };
        const errors = mountApi(() => useMergedFormErrors(form)).api;

        expect(errors.value).toEqual({
            email: 'Use another address.',
            password: 'Too short.',
        });
    });

    it('lets the form error win when both name the same field', () => {
        inertia.props = reactive({ errors: { email: 'shared' } });

        const form = { errors: { email: 'local' } };
        const errors = mountApi(() => useMergedFormErrors(form)).api;

        expect(errors.value.email).toBe('local');
    });
});
