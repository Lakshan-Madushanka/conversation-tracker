import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import Plans from '@/pages/billing/Plans.vue';
import type { BillingOverview } from '@/types';

const inertia = vi.hoisted(() => ({
    url: '/plans',
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', render: () => null },
    usePage: () => ({
        url: inertia.url,
        props: {
            auth: { user: { role: 'learner' } },
            flash: {},
        },
    }),
}));

const billingOverview: BillingOverview = {
    offered: true,
    plans: [],
    common_features: [],
    agreement: { version: 'v1', accepted: true },
    trial: {
        available: false,
        used: false,
        on_trial: false,
        ends_at: null,
        days: 0,
        credits: 0,
    },
    subscription: {
        subscribed: false,
        on_trial: false,
        on_grace_period: false,
        ends_at: null,
        current_plan: null,
        scheduled_plan: null,
    },
    premium: false,
};

describe('billing checkout return alerts', () => {
    beforeEach(() => {
        inertia.url = '/plans';
    });

    it('confirms checkout completion and notes subscription confirmation may take a moment', () => {
        inertia.url = '/plans?checkout=success';

        const wrapper = mount(Plans, { props: billingOverview });

        expect(wrapper.text()).toContain('Checkout completed');
        expect(wrapper.text()).toContain(
            'Stripe is confirming your subscription now',
        );

        wrapper.unmount();
    });

    it('explains checkout cancellation without inventing a payment failure reason', () => {
        inertia.url = '/plans?checkout=cancelled';

        const wrapper = mount(Plans, { props: billingOverview });

        expect(wrapper.text()).toContain('Checkout cancelled');
        expect(wrapper.text()).toContain(
            'Stripe does not provide a reason for this cancellation',
        );

        wrapper.unmount();
    });
});
