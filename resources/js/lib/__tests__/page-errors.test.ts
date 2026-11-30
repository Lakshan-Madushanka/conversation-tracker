import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    notifyPageLoadFailure,
    registerPageErrorHandling,
} from '@/lib/page-errors';

vi.mock('vue-sonner', () => ({
    toast: { error: vi.fn() },
}));

beforeEach(() => {
    vi.clearAllMocks();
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
        const on = vi.spyOn(router, 'on').mockImplementation(() => () => {});

        registerPageErrorHandling();

        expect(on).toHaveBeenCalledWith('networkError', expect.any(Function));

        const handler = on.mock.calls[0]?.[1] as (event: Event) => void;
        const event = new Event('networkError', { cancelable: true });
        const preventDefault = vi.spyOn(event, 'preventDefault');

        handler(event);

        expect(preventDefault).toHaveBeenCalledOnce();
        expect(toast.error).toHaveBeenCalledOnce();
    });
});
