import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import NotificationBell from '@/components/NotificationBell.vue';
import type { BillingNotification, NotificationChip } from '@/types';

const visited = vi.hoisted(() => vi.fn());
const requested = vi.hoisted(() => [] as string[]);
const feed = vi.hoisted(() => ({
    unread: 0,
    items: [] as BillingNotification[],
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { visit: (url: string) => visited(url) },
}));

vi.mock('@/lib/http', () => ({
    jsonRequest: (url: string) => {
        requested.push(url);

        const body = url.endsWith('/recent')
            ? { items: feed.items }
            : {
                  unread_count: feed.unread,
                  counts: [] as NotificationChip[],
                  alerts: [] as BillingNotification[],
              };

        return Promise.resolve({
            ok: true,
            json: async () => body,
        } as Response);
    },
}));

/**
 * The bell keeps a document listener and an interval, so a mounted instance that
 * outlives its test would answer the next one's visibility changes.
 */
let mounted: VueWrapper | undefined;

function notice(
    overrides: Partial<BillingNotification> = {},
): BillingNotification {
    return {
        id: 'n-1',
        event: 'payment_failed',
        title: 'We could not take your Premium payment',
        lines: [
            'Stripe could not take the latest payment for your Premium subscription.',
        ],
        action: { label: 'Manage your plan', url: '/plans' },
        variant: 'error',
        variant_label: 'Error',
        alert: true,
        read: false,
        created_at: new Date().toISOString(),
        ...overrides,
    };
}

function mountBell() {
    mounted = mount(NotificationBell, { attachTo: document.body });

    return mounted;
}

/** The popover is portalled to the body, so it is read from there. */
function popoverContent() {
    return document.body.querySelector('[data-slot="popover-content"]');
}

function summaryPolls(): number {
    return requested.filter((url) => url.endsWith('/summary')).length;
}

function setVisibility(state: 'visible' | 'hidden'): void {
    Object.defineProperty(document, 'visibilityState', {
        configurable: true,
        get: () => state,
    });
    document.dispatchEvent(new Event('visibilitychange'));
}

beforeEach(() => {
    vi.useFakeTimers();
    feed.unread = 0;
    feed.items = [];
    requested.length = 0;
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    vi.useRealTimers();
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('the notification bell', () => {
    it('raises the badge and its accessible name with the unread tally', async () => {
        feed.unread = 4;
        const wrapper = mountBell();

        await flushPromises();

        expect(wrapper.get('button').text()).toContain('4');
        expect(wrapper.get('button').attributes('aria-label')).toBe(
            'Notifications, 4 unread',
        );
    });

    it('keeps a large tally short on the badge and exact for a reader', async () => {
        feed.unread = 42;
        const wrapper = mountBell();

        await flushPromises();

        expect(wrapper.get('button').text()).toContain('9+');
        expect(wrapper.get('button').attributes('aria-label')).toBe(
            'Notifications, 42 unread',
        );
    });

    it('stays silent when nothing is unread', async () => {
        const wrapper = mountBell();

        await flushPromises();

        expect(wrapper.get('button').text()).toBe('');
        expect(wrapper.get('button').attributes('aria-label')).toBe(
            'Notifications',
        );
    });

    it('checks once a minute while the page is visible and stops when it is hidden', async () => {
        mountBell();
        await flushPromises();

        expect(requested).toEqual(['/notifications/summary']);

        vi.advanceTimersByTime(60_000);
        await flushPromises();

        expect(summaryPolls()).toBe(2);

        setVisibility('hidden');
        await flushPromises();
        vi.advanceTimersByTime(180_000);
        await flushPromises();

        expect(summaryPolls()).toBe(2);

        setVisibility('visible');
        await flushPromises();

        expect(summaryPolls()).toBe(3);
    });

    it('previews the newest notices in their severity styling with a link to the inbox', async () => {
        feed.items = [
            notice(),
            notice({
                id: 'n-2',
                variant: 'warning',
                title: 'Your free Premium trial ends soon',
            }),
        ];
        const wrapper = mountBell();

        await flushPromises();
        await wrapper.get('button').trigger('click');
        await flushPromises();

        const content = popoverContent();

        expect(requested).toContain('/notifications/recent');
        expect(content?.textContent).toContain(
            'We could not take your Premium payment',
        );
        expect(content?.textContent).toContain(
            'Your free Premium trial ends soon',
        );
        expect(
            content
                ?.querySelector('[data-slot="alert"]')
                ?.getAttribute('class'),
        ).toMatch(/bg-rose-50/);
        expect(
            content?.querySelector('a[href="/notifications"]')?.textContent,
        ).toContain('View all');
    });

    it('folds the preview away when there is nothing to read', async () => {
        const wrapper = mountBell();

        await flushPromises();
        await wrapper.get('button').trigger('click');
        await flushPromises();

        expect(popoverContent()?.textContent).toContain('Nothing to read yet');
    });

    it('marks a previewed notice read before it follows the action link', async () => {
        feed.items = [notice()];
        const wrapper = mountBell();

        await flushPromises();
        await wrapper.get('button').trigger('click');
        await flushPromises();

        const link = popoverContent()?.querySelector('a[href="/plans"]');

        (link as HTMLAnchorElement).click();
        await flushPromises();

        expect(requested).toContain('/notifications/n-1/read');
        expect(visited).toHaveBeenCalledWith('/plans');
    });
});
