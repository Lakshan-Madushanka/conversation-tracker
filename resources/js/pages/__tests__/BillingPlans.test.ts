import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import Plans from '@/pages/billing/Plans.vue';
import type { BillingOverview, BillingPlan } from '@/types';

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

const starterPlan: BillingPlan = {
    value: 'starter',
    name: 'Starter',
    label: null,
    description: null,
    price: '$8.00',
    credits: 500,
    credit_value: '0.016',
    configured: true,
    current: true,
    scheduled: false,
    features: [],
};

const plusPlan: BillingPlan = {
    ...starterPlan,
    value: 'plus',
    name: 'Plus',
    price: '$16.00',
    credits: 1200,
    current: false,
};

const subscribedOverview: BillingOverview = {
    ...billingOverview,
    plans: [starterPlan, plusPlan],
    subscription: {
        subscribed: true,
        on_trial: false,
        on_grace_period: false,
        ends_at: null,
        current_plan: 'Starter',
        scheduled_plan: null,
    },
    premium: true,
};

const gracePeriodOverview: BillingOverview = {
    ...subscribedOverview,
    plans: [
        { ...starterPlan, current: false },
        { ...plusPlan, current: true },
    ],
    subscription: {
        ...subscribedOverview.subscription,
        on_grace_period: true,
        current_plan: 'Plus',
        ends_at: '2027-01-01T00:00:00Z',
    },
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
        expect(wrapper.get('[data-slot="alert"]').classes()).toContain(
            'bg-emerald-50',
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

describe('billing plan highlights and actions', () => {
    beforeEach(() => {
        inertia.url = '/plans';
    });

    it('highlights the current plan and marks cancellation as destructive', () => {
        const wrapper = mount(Plans, { props: subscribedOverview });

        const currentPlan = wrapper.get('[aria-label="Current plan details"]');
        const cancelButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Cancel at period end');

        expect(currentPlan.text()).toContain('Starter');
        expect(currentPlan.text()).toContain('$8.00');
        expect(currentPlan.classes()).toContain('bg-emerald-50/70');
        expect(cancelButton?.classes()).toContain('text-destructive');

        wrapper.unmount();
    });

    it('asks before cancelling an active subscription', async () => {
        const wrapper = mount(Plans, {
            props: subscribedOverview,
            attachTo: document.body,
        });
        const cancelButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Cancel at period end');

        await cancelButton?.trigger('click');

        expect(document.body.textContent).toContain(
            'Cancel your subscription?',
        );
        expect(document.body.textContent).toContain(
            'Any scheduled plan change will also be removed.',
        );
        expect(document.body.textContent).toContain('Cancel subscription');

        wrapper.unmount();
    });

    it('explains the prorated charge before an upgrade', async () => {
        const wrapper = mount(Plans, {
            props: subscribedOverview,
            attachTo: document.body,
        });
        const upgradeButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Upgrade to Plus');

        await upgradeButton?.trigger('click');

        expect(document.body.textContent).toContain('Upgrade to Plus?');
        expect(document.body.textContent).toContain(
            'prorated charge for the remaining billing period',
        );
        expect(document.body.textContent).toContain('Upgrade now');

        wrapper.unmount();
    });

    it('confirms a downgrade will take effect at renewal', async () => {
        const wrapper = mount(Plans, {
            props: gracePeriodOverview,
            attachTo: document.body,
        });
        const downgradeButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Change to Starter');

        await downgradeButton?.trigger('click');

        expect(document.body.textContent).toContain('Change to Starter?');
        expect(document.body.textContent).toContain(
            'stays active until renewal',
        );
        expect(document.body.textContent).toContain('$8.00 per month');
        expect(document.body.textContent).toContain('Schedule change');

        wrapper.unmount();
    });

    it('confirms resuming removes the scheduled cancellation', async () => {
        const wrapper = mount(Plans, {
            props: gracePeriodOverview,
            attachTo: document.body,
        });
        const resumeButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Keep my subscription');

        await resumeButton?.trigger('click');

        expect(document.body.textContent).toContain(
            'Resume your subscription?',
        );
        expect(document.body.textContent).toContain(
            'This removes the cancellation.',
        );
        expect(document.body.textContent).toContain('Leave it cancelled');

        wrapper.unmount();
    });

    it('styles the free trial as a positive action', () => {
        const wrapper = mount(Plans, {
            props: {
                ...billingOverview,
                trial: {
                    ...billingOverview.trial,
                    available: true,
                    days: 7,
                    credits: 250,
                },
            },
        });

        const trialButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Start the free trial');

        expect(trialButton?.classes()).toContain('bg-emerald-600');

        wrapper.unmount();
    });
});
