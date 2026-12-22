import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import Finance from '@/pages/admin/Finance.vue';
import type { FinanceDashboard } from '@/types';

function financeDashboard(
    overrides: Partial<FinanceDashboard> = {},
): FinanceDashboard {
    return {
        currency: 'usd',
        period: 'day',
        period_label: 'By day',
        trend_label: 'Day',
        selection: { month: '2026-12' },
        range: {
            from: '2026-12-01',
            to: '2026-12-31',
            label: '1–31 Dec 2026',
        },
        totals: {
            trial_credits_used: '10.000000',
            trial_ai_cost_dollars: '1.00000000',
            ai_cost_dollars: '3.00000000',
            outcome_dollars: '3.35000000',
            net_dollars: '8.65000000',
            income_cents: 1200,
            ai_cost_cents: 300,
            platform_charge_cents: 180,
            stripe_fee_cents: 35,
            refund_cents: 0,
            outcome_cents: 335,
            net_cents: 865,
            trial_ai_cost_cents: 100,
        },
        series: [
            {
                trial_ai_cost_dollars: '1.00000000',
                outcome_dollars: '3.35000000',
                net_dollars: '8.65000000',
                key: '2026-12-01',
                label: '1 Dec',
                income_cents: 1200,
                outcome_cents: 335,
                net_cents: 865,
                trial_ai_cost_cents: 100,
            },
        ],
        subscriptions: {
            mrr_cents: 1200,
            active_subscribers: 2,
            on_trial: 1,
            trials_started: 3,
            trials_converted: 2,
            conversion_rate: 0.6667,
            as_of: '2026-12-16',
            history_starts_at: '2026-12-10',
        },
        ...overrides,
    };
}

function linkByText(
    wrapper: ReturnType<typeof mount>,
    text: string,
): ReturnType<ReturnType<typeof mount>['find']> | undefined {
    return wrapper.findAll('a').find((anchor) => anchor.text().includes(text));
}

describe('the finance dashboard', () => {
    it('shows sub-cent trial costs and outcomes', () => {
        const props = financeDashboard();
        props.totals.trial_ai_cost_dollars = '0.00012500';
        props.totals.outcome_dollars = '0.00012500';
        props.series[0].trial_ai_cost_dollars = '0.00012500';
        props.series[0].outcome_dollars = '0.00012500';

        const wrapper = mount(Finance, { props });

        expect(wrapper.text()).toContain('0.000125');
        expect(wrapper.find('tbody').text()).toContain('0.000125');
        wrapper.unmount();
    });

    it('shows the range, trend label, as-of caption and trend row key', () => {
        const props = financeDashboard();
        const wrapper = mount(Finance, { props });

        expect(wrapper.text()).toContain('1–31 Dec 2026');
        expect(wrapper.text()).toContain('Day');
        expect(wrapper.text()).toContain('As of');
        expect(wrapper.text()).toContain('Trials started and converted within');
        expect(wrapper.text()).toContain('1 Dec');
        expect(wrapper.text()).toContain('Trial AI cost');
        expect(wrapper.text()).not.toContain('Subscription history begins');

        wrapper.unmount();
    });

    it('notes when the range precedes the first subscription snapshot', () => {
        const props = financeDashboard({
            selection: { month: '2026-11' },
            range: {
                from: '2026-11-01',
                to: '2026-11-30',
                label: '1–30 Nov 2026',
            },
            subscriptions: {
                ...financeDashboard().subscriptions,
                mrr_cents: 0,
                active_subscribers: 0,
                on_trial: 0,
                trials_started: 0,
                trials_converted: 0,
                conversion_rate: 0,
                as_of: '2026-11-30',
                history_starts_at: '2026-12-10',
            },
        });
        const wrapper = mount(Finance, { props });

        expect(wrapper.text()).toContain('Subscription history begins');

        wrapper.unmount();
    });

    it('tracks the selected range in both CSV export links and trend header', async () => {
        const wrapper = mount(Finance, {
            props: financeDashboard(),
        });

        expect(
            linkByText(wrapper, 'Transactions CSV')?.attributes('href'),
        ).toBe(
            '/admin/finance/exports/transactions?from=2026-12-01&to=2026-12-31',
        );
        expect(linkByText(wrapper, 'Daily CSV')?.attributes('href')).toBe(
            '/admin/finance/exports/daily?from=2026-12-01&to=2026-12-31',
        );

        await wrapper.setProps(
            financeDashboard({
                period: 'week',
                period_label: 'By week',
                trend_label: 'Week starting',
                selection: { from_month: '2026-03', to_month: '2026-05' },
                range: {
                    from: '2026-03-01',
                    to: '2026-05-31',
                    label: 'Mar – May 2026',
                },
            }),
        );

        expect(linkByText(wrapper, 'Weekly CSV')?.attributes('href')).toBe(
            '/admin/finance/exports/daily?from=2026-03-01&to=2026-05-31',
        );
        expect(linkByText(wrapper, 'Daily CSV')).toBeUndefined();

        await wrapper.setProps(
            financeDashboard({
                period: 'month',
                period_label: 'By month',
                trend_label: 'Month',
                selection: { from_year: '2024', to_year: '2026' },
                range: {
                    from: '2024-01-01',
                    to: '2026-12-31',
                    label: '2024 – 2026',
                },
            }),
        );

        expect(wrapper.text()).toContain('2024 – 2026');
        expect(wrapper.text()).toContain('Month');
        expect(
            linkByText(wrapper, 'Transactions CSV')?.attributes('href'),
        ).toBe(
            '/admin/finance/exports/transactions?from=2024-01-01&to=2026-12-31',
        );
        expect(linkByText(wrapper, 'Monthly CSV')?.attributes('href')).toBe(
            '/admin/finance/exports/daily?from=2024-01-01&to=2026-12-31',
        );
        expect(linkByText(wrapper, 'Weekly CSV')).toBeUndefined();

        wrapper.unmount();
    });
});
