import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import NotificationAlerts from '@/components/NotificationAlerts.vue';
import type { BillingNotification, NotificationChip } from '@/types';

/** The global events the component subscribed to, so a test can fire them. */
const listeners = vi.hoisted(() => new Map<string, () => void>());
const posted = vi.hoisted(() => [] as string[]);
const banners = vi.hoisted(() => [] as BillingNotification[]);
const unreadCount = vi.hoisted(() => ({ value: 0 }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: {
        on: (event: string, callback: () => void) => {
            listeners.set(event, callback);

            return () => listeners.delete(event);
        },
    },
}));

vi.mock('@/lib/http', () => ({
    jsonRequest: (url: string, init?: RequestInit) => {
        if (init?.method === 'POST') {
            posted.push(url);
            // The endpoint marks the notice and its same-key copies read, so the
            // fake drops it from the alert set the same way.
            const acknowledged = url.split('/')[2];
            banners.splice(
                0,
                banners.length,
                ...banners.filter((row) => row.id !== acknowledged),
            );

            return Promise.resolve(new Response(null, { status: 204 }));
        }

        return Promise.resolve({
            ok: true,
            json: async () =>
                ({
                    unread_count: unreadCount.value,
                    counts: [] as NotificationChip[],
                    alerts: banners.map((banner) => ({ ...banner })),
                }) satisfies NotificationSummaryShape,
        } as Response);
    },
}));

type NotificationSummaryShape = {
    unread_count: number;
    counts: NotificationChip[];
    alerts: BillingNotification[];
};

function banner(
    overrides: Partial<BillingNotification> = {},
): BillingNotification {
    return {
        id: 'a-1',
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

let mounted: VueWrapper | undefined;

function mountBanners() {
    mounted = mount(NotificationAlerts, { attachTo: document.body });

    return mounted;
}

beforeEach(() => {
    posted.length = 0;
    banners.length = 0;
    listeners.clear();
    unreadCount.value = 0;
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
});

describe('the pinned alerts', () => {
    it('renders only the alerts the summary reports, one banner each', async () => {
        banners.push(
            banner(),
            banner({
                id: 'a-2',
                event: 'plan_details_changed',
                title: 'Your plan details are changing',
                variant: 'warning',
                variant_label: 'Warning',
            }),
        );
        unreadCount.value = 9;

        const wrapper = mountBanners();
        await flushPromises();

        const rows = wrapper.findAll('[data-slot="alert"]');

        expect(rows).toHaveLength(2);
        expect(rows[0].classes().join(' ')).toMatch(/bg-rose-50/);
        expect(rows[1].classes().join(' ')).toMatch(/bg-amber-50/);
        expect(wrapper.text()).toContain('Your plan details are changing');
        // The rest of the inbox stays in the inbox; a banner count is not a tally.
        expect(wrapper.text()).not.toContain('9');
    });

    it('stays out of the way while the account has nothing to acknowledge', async () => {
        unreadCount.value = 4;
        const wrapper = mountBanners();

        await flushPromises();

        expect(wrapper.find('[data-slot="alert"]').exists()).toBe(false);
    });

    it('removes the banner the moment it is dismissed and marks it read', async () => {
        banners.push(banner());
        const wrapper = mountBanners();

        await flushPromises();
        await wrapper.get('[aria-label="Dismiss this alert"]').trigger('click');
        await flushPromises();

        expect(wrapper.find('[data-slot="alert"]').exists()).toBe(false);
        expect(posted).toEqual(['/notifications/a-1/read']);
    });

    it('re-reads the pinned set after each visit', async () => {
        const wrapper = mountBanners();

        await flushPromises();

        expect(wrapper.text()).toBe('');

        banners.push(banner({ id: 'a-9', title: 'Plan price sync failed' }));
        listeners.get('navigate')?.();
        await flushPromises();

        expect(wrapper.text()).toContain('Plan price sync failed');

        banners.length = 0;
        listeners.get('navigate')?.();
        await flushPromises();

        expect(wrapper.text()).toBe('');
    });
});
