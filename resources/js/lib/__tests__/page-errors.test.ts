import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    notifyPageLoadFailure,
    registerPageErrorHandling,
} from '@/lib/page-errors';

vi.mock('vue-sonner', () => ({
    toast: { error: vi.fn() },
}));

type ThrottleEvent = {
    detail: {
        response: {
            status: number;
            headers: Record<string, string>;
        };
    };
    preventDefault: () => void;
};

type RegisteredHandler = (event: ThrottleEvent) => void;

/** The handlers the app passed to the router, kept as it registers them. */
const handlers: Record<string, RegisteredHandler> = {};

function handlerFor(name: string): RegisteredHandler {
    const handler = handlers[name];

    if (handler === undefined) {
        throw new Error(`No handler registered for ${name}.`);
    }

    return handler;
}

function throttleEvent(
    status: number,
    headers: Record<string, string>,
): ThrottleEvent {
    return {
        detail: { response: { status, headers } },
        preventDefault: vi.fn(),
    };
}

beforeEach(() => {
    vi.clearAllMocks();

    for (const name of Object.keys(handlers)) {
        delete handlers[name];
    }

    vi.spyOn(router, 'on').mockImplementation((...args) => {
        const [name, handler] = args;

        handlers[String(name)] = handler as unknown as RegisteredHandler;

        return () => {};
    });
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('page load failures', () => {
    it('offers a calm retry with no invented numbers', () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});

        notifyPageLoadFailure();

        expect(toast.error).toHaveBeenCalledWith(
            'We couldn’t load that page.',
            expect.objectContaining({
                description:
                    'Your saved practice is safe. Check your connection and try again.',
                action: expect.objectContaining({ label: 'Try again' }),
            }),
        );

        const options = vi.mocked(toast.error).mock.calls[0]?.[1] as
            | { action?: { onClick?: () => void } }
            | undefined;

        options?.action?.onClick?.();

        expect(reload).toHaveBeenCalledOnce();
    });

    it('handles an Inertia network error instead of leaving a blank page', () => {
        registerPageErrorHandling();

        const handler = handlerFor('networkError');
        const event = new Event('networkError', { cancelable: true });
        const preventDefault = vi.spyOn(event, 'preventDefault');

        handler(event as unknown as ThrottleEvent);

        expect(preventDefault).toHaveBeenCalledOnce();
        expect(toast.error).toHaveBeenCalledOnce();
    });
});

describe('a throttled form', () => {
    it('follows the redirect back to the screen it was submitted from', () => {
        const visit = vi.spyOn(router, 'visit').mockImplementation(() => {});

        registerPageErrorHandling();

        const event = throttleEvent(429, { location: '/login' });

        handlerFor('httpException')(event);

        expect(event.preventDefault).toHaveBeenCalledOnce();
        expect(visit).toHaveBeenCalledWith('/login', {
            preserveScroll: true,
        });
    });

    it('leaves a 429 with nowhere to go to the default response', () => {
        const visit = vi.spyOn(router, 'visit').mockImplementation(() => {});

        registerPageErrorHandling();

        const event = throttleEvent(429, {});

        handlerFor('httpException')(event);

        expect(event.preventDefault).not.toHaveBeenCalled();
        expect(visit).not.toHaveBeenCalled();
    });

    it('ignores an exception that is not a throttle', () => {
        const visit = vi.spyOn(router, 'visit').mockImplementation(() => {});

        registerPageErrorHandling();

        const event = throttleEvent(500, { location: '/login' });

        handlerFor('httpException')(event);

        expect(event.preventDefault).not.toHaveBeenCalled();
        expect(visit).not.toHaveBeenCalled();
    });
});
