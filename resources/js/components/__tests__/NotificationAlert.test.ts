import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import NotificationAlert from '@/components/NotificationAlert.vue';
import type { BillingNotification } from '@/types';

const visited = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { visit: (url: string) => visited(url) },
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
        created_at: new Date(Date.now() - 7_200_000).toISOString(),
        ...overrides,
    };
}

function mountRow(
    overrides: Partial<BillingNotification> = {},
    props: { compact?: boolean; dismissible?: boolean } = {},
) {
    return mount(NotificationAlert, {
        props: { notification: notice(overrides), ...props },
    });
}

afterEach(() => {
    visited.mockClear();
});

describe('NotificationAlert', () => {
    it.each([
        ['success', /emerald/, 'lucide-circle-check'],
        ['warning', /amber/, 'lucide-triangle-alert'],
        ['error', /rose/, 'lucide-circle-x'],
    ] as const)(
        'styles a %s notice with its own tint and icon',
        (variant, tint, icon) => {
            const wrapper = mountRow({ variant, variant_label: variant });
            const alert = wrapper.get('[data-slot="alert"]');

            expect(alert.classes().join(' ')).toMatch(tint);
            expect(
                alert.element
                    .querySelector(':scope > svg')
                    ?.getAttribute('class'),
            ).toContain(icon);
        },
    );

    it('names the severity in words and marks an unread notice as new', () => {
        const wrapper = mountRow();

        expect(wrapper.get('.sr-only').text()).toBe('Error:');
        expect(wrapper.text()).toContain('New');
    });

    it('drops the tint and the new marker once a notice is read', () => {
        const wrapper = mountRow({ read: true });
        const alert = wrapper.get('[data-slot="alert"]');

        expect(alert.classes().join(' ')).not.toMatch(/rose/);
        expect(wrapper.text()).not.toContain('New');
    });

    it('shows every detail line unless the row is folded for the bell', () => {
        const folded = mountRow({}, { compact: true });

        expect(folded.findAll('li')).toHaveLength(0);
        expect(folded.text()).toContain(
            'Stripe could not take the latest payment',
        );
        expect(folded.text()).not.toContain(
            'Premium stays open while Stripe retries',
        );
        expect(mountRow().findAll('li')).toHaveLength(2);
    });

    it('marks the notice read before it leaves for the action target', async () => {
        const wrapper = mountRow();

        await wrapper.get('a').trigger('click');
        await flushPromises();

        expect(wrapper.emitted('read')).toEqual([['n-1']]);
        expect(visited).toHaveBeenCalledWith('/plans');
    });

    it('offers a dismiss control only where the surface asks for one', async () => {
        expect(
            mountRow().find('[aria-label="Dismiss this alert"]').exists(),
        ).toBe(false);

        const dismissible = mountRow({}, { dismissible: true });

        await dismissible
            .get('[aria-label="Dismiss this alert"]')
            .trigger('click');

        expect(dismissible.emitted('dismiss')).toEqual([['n-1']]);
    });
});
