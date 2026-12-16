import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { router } from '@inertiajs/vue3';
import Notifications from '@/pages/Notifications.vue';
import type { BillingNotification, NotificationChip } from '@/types';
import type { LaravelPaginator } from '@/types/types';

/** Every URL the page posts to, so the acknowledge flows can be read back. */
const posted = vi.hoisted(() => [] as string[]);

vi.mock('@/lib/http', () => ({
    jsonRequest: (url: string) => {
        posted.push(url);

        return Promise.resolve(new Response(null, { status: 204 }));
    },
}));

function notice(
    overrides: Partial<BillingNotification> = {},
): BillingNotification {
    return {
        id: 'n-1',
        event: 'payment_failed',
        title: 'We could not take your Premium payment',
        lines: [
            'Stripe could not take the latest payment for your Premium subscription.',
            'Premium stays open while Stripe retries the payment.',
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

function chips(
    overrides: Partial<Record<NotificationChip['variant'], number>> = {},
): NotificationChip[] {
    return [
        {
            variant: 'success',
            label: 'Success',
            plural_label: 'Successes',
            count: overrides.success ?? 2,
        },
        {
            variant: 'warning',
            label: 'Warning',
            plural_label: 'Warnings',
            count: overrides.warning ?? 1,
        },
        {
            variant: 'error',
            label: 'Error',
            plural_label: 'Errors',
            count: overrides.error ?? 1,
        },
    ];
}

function paginator(
    rows: BillingNotification[],
    overrides: Partial<LaravelPaginator<BillingNotification>> = {},
): LaravelPaginator<BillingNotification> {
    return {
        current_page: 1,
        data: rows,
        first_page_url: '/notifications',
        from: rows.length === 0 ? null : 1,
        last_page: 1,
        last_page_url: '/notifications',
        links: [],
        next_page_url: null,
        path: '/notifications',
        per_page: 20,
        prev_page_url: null,
        to: rows.length === 0 ? null : rows.length,
        total: rows.length,
        ...overrides,
    };
}

function mountPage(
    overrides: Partial<{
        items: LaravelPaginator<BillingNotification>;
        counts: NotificationChip[];
        filters: { variant: BillingNotification['variant'] | null };
    }> = {},
) {
    return mount(Notifications, {
        props: {
            items: paginator([
                notice(),
                notice({ id: 'n-2', variant: 'warning', read: true }),
            ]),
            counts: chips(),
            filters: { variant: null },
            ...overrides,
        },
    });
}

function chipButton(wrapper: ReturnType<typeof mountPage>, label: string) {
    const button = wrapper
        .findAll('button')
        .find((each) =>
            each.text().replace(/\s+/gu, ' ').trim().startsWith(label),
        );

    if (button === undefined) {
        throw new Error(`No filter chip labelled "${label}".`);
    }

    return button;
}

afterEach(() => {
    vi.restoreAllMocks();
    posted.length = 0;
});

describe('the notifications inbox', () => {
    it('lists each notice with its severity styling and unread marker', () => {
        const wrapper = mountPage();
        const rows = wrapper.findAll('[data-slot="alert"]');

        expect(rows).toHaveLength(2);
        expect(wrapper.text()).toContain(
            'We could not take your Premium payment',
        );
        expect(rows[0].classes().join(' ')).toMatch(/bg-rose-50/);
        expect(rows[1].classes().join(' ')).not.toMatch(/amber/);
        expect(wrapper.text()).toContain('Showing 1–2 of 2 notices');
    });

    it('shows every variant total even while one filter is active', () => {
        const wrapper = mountPage({
            items: paginator([notice()], { total: 1, to: 1 }),
            filters: { variant: 'error' },
        });
        const text = wrapper.text();

        expect(text).toContain('Errors');
        expect(text).toContain('Warnings');
        expect(text).toContain('Successes');
        expect(text).toContain('1 unread on this page');
    });

    it('requests the errors filter through the address, keeping page state', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        const wrapper = mountPage();

        await chipButton(wrapper, 'Errors').trigger('click');

        const call = get.mock.calls.at(-1);

        expect(call?.[0]).toBe('/notifications?variant=error');
        expect(call?.[2]).toMatchObject({
            only: ['items', 'filters'],
            preserveState: true,
            replace: true,
        });
    });

    it('waits for its own response instead of showing the previous filter rows', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        const wrapper = mountPage({
            items: paginator([notice()], { total: 1, to: 1 }),
            filters: { variant: 'error' },
        });

        await chipButton(wrapper, 'Warnings').trigger('click');

        expect(get.mock.calls.at(-1)?.[0]).toBe(
            '/notifications?variant=warning',
        );
        expect(wrapper.text()).toContain('Loading these notices');
        expect(wrapper.text()).not.toContain(
            'We could not take your Premium payment',
        );

        await wrapper.setProps({
            items: paginator([], { total: 0 }),
            filters: { variant: 'warning' },
        });

        expect(wrapper.text()).toContain('No Warnings');
        expect(wrapper.text()).not.toContain('Loading these notices');
    });

    it('states that there are no errors rather than rendering an empty list', () => {
        const wrapper = mountPage({
            items: paginator([], { total: 0 }),
            counts: chips({ error: 0, warning: 0, success: 0 }),
            filters: { variant: 'error' },
        });

        expect(wrapper.text()).toContain('No Errors');
        expect(wrapper.find('[role="status"]').exists()).toBe(false);
    });

    it('acknowledges a notice through its own read endpoint and refreshes the list', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        const wrapper = mountPage();

        await wrapper
            .findAll('[aria-label="Dismiss this alert"]')[0]
            .trigger('click');
        await flushPromises();

        expect(posted).toEqual(['/notifications/n-1/read']);
        expect(reload).toHaveBeenCalledWith({ only: ['items', 'counts'] });
    });

    it('clears the whole inbox with one request', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        const wrapper = mountPage();

        await chipButton(wrapper, 'Mark all as read').trigger('click');
        await flushPromises();

        expect(posted).toEqual(['/notifications/read-all']);
        expect(reload).toHaveBeenCalled();
    });
});
