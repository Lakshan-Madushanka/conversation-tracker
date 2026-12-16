import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { formatCredits, formatCurrency, shortDate } from '@/lib/format';
import Dashboard from '@/pages/admin/Dashboard.vue';
import type { AdminAccountRow, AdminDashboard } from '@/types';

function account(overrides: Partial<AdminAccountRow> = {}): AdminAccountRow {
    return {
        id: 1,
        name: 'Ada Lovelace',
        email: 'ada@example.test',
        role: 'learner',
        role_label: 'Learner',
        verified: true,
        status: 'active',
        status_label: 'Active',
        created_at: '2026-12-10T09:00:00.000000Z',
        last_sign_in_at: null,
        ...overrides,
    };
}

function dashboard(overrides: Partial<AdminDashboard> = {}): AdminDashboard {
    return {
        currency: 'usd',
        window: {
            period: 'last30',
            label: 'Last 30 days',
            from: '2026-11-16',
            to: '2026-12-16',
        },
        finance: {
            mrr_cents: 2500,
            active_subscribers: 3,
            on_trial: 2,
            income_cents: 12000,
            net_cents: -450,
        },
        attention: {
            past_due: 2,
            grace: 1,
            net_negative: 3,
            negative_margin: 4,
            outstanding_credits: '35.000000',
        },
        activity: [
            {
                id: 2,
                label: 'Account suspended',
                actor: 'Ada Admin',
                created_at: '2026-12-16T08:00:00Z',
            },
            {
                id: 1,
                label: 'Credits expired',
                actor: 'System',
                created_at: null,
            },
        ],
        newest_accounts: [
            account(),
            account({
                id: 2,
                name: 'Grace Hopper',
                email: 'grace@example.test',
                status: 'suspended',
                status_label: 'Suspended',
            }),
        ],
        ...overrides,
    };
}

function quietAttention(): AdminDashboard['attention'] {
    return {
        past_due: 0,
        grace: 0,
        net_negative: 0,
        negative_margin: 0,
        outstanding_credits: '0.000000',
    };
}

function linkByText(
    wrapper: ReturnType<typeof mount>,
    text: string,
): ReturnType<ReturnType<typeof mount>['find']> | undefined {
    return wrapper.findAll('a').find((anchor) => anchor.text().includes(text));
}

describe('the admin overview dashboard', () => {
    it('shows the finance pulse, window and negative net styling', () => {
        const props = dashboard();
        const wrapper = mount(Dashboard, { props });

        expect(wrapper.find('h1').text()).toBe('Overview');
        expect(wrapper.text()).toContain('Last 30 days');
        expect(wrapper.text()).toContain(shortDate(props.window.from));
        expect(wrapper.text()).toContain(shortDate(props.window.to));

        expect(linkByText(wrapper, 'Open Finance')?.attributes('href')).toBe(
            '/admin/finance',
        );

        const text = wrapper.text();

        expect(text).toContain('MRR');
        expect(text).toContain(formatCurrency(2500, 'usd'));
        expect(text).toContain('Active subscribers');
        expect(text).toContain('3');
        expect(text).toContain('Trials running');
        expect(text).toContain('2');
        expect(text).toContain('Income · last 30 days');
        expect(text).toContain(formatCurrency(12000, 'usd'));
        expect(text).toContain('Net profit · last 30 days');
        expect(text).toContain(formatCurrency(-450, 'usd'));
        expect(text).toContain('Below zero — costs exceed income');

        const negativeValue = wrapper
            .findAll('p')
            .find((paragraph) => paragraph.classes('text-destructive'));

        expect(negativeValue?.text()).toBe(formatCurrency(-450, 'usd'));
    });

    it('lists each alert with its count and filtered screen, plus live credits', () => {
        const wrapper = mount(Dashboard, { props: dashboard() });

        expect(linkByText(wrapper, 'Nothing needs attention')).toBeUndefined();

        const expected: [string, string][] = [
            ['Past-due subscribers', '/admin/subscribers?status=past_due'],
            ['Canceled with access (grace)', '/admin/subscribers?status=grace'],
            [
                'Net-negative subscribers · last 30 days',
                '/admin/subscribers?status=all&period=last30&net_negative=1',
            ],
            [
                'Negative-margin accounts · last 30 days',
                '/admin/finance/risk?days=30',
            ],
        ];

        for (const [label, href] of expected) {
            const link = linkByText(wrapper, label);

            expect(link, `missing alert ${label}`).toBeDefined();
            expect(link?.attributes('href')).toBe(href);
        }

        expect(linkByText(wrapper, 'Past-due subscribers')?.text()).toContain(
            '2',
        );
        expect(
            linkByText(wrapper, 'Negative-margin accounts')?.text(),
        ).toContain('4');

        const credits = linkByText(wrapper, 'Outstanding credits');

        expect(credits?.attributes('href')).toBe(
            '/admin/finance/credit-health?days=30',
        );
        expect(credits?.text()).toContain(formatCredits('35.000000'));
        expect(credits?.text()).toContain('credits');
    });

    it('shows the all-clear state while keeping the live credit balance', () => {
        const wrapper = mount(Dashboard, {
            props: dashboard({
                attention: quietAttention(),
                activity: [],
                newest_accounts: [],
            }),
        });

        expect(wrapper.text()).toContain('Nothing needs attention');
        expect(
            wrapper
                .find('a[href="/admin/subscribers?status=past_due"]')
                .exists(),
        ).toBe(false);
        expect(
            wrapper.find('a[href="/admin/finance/risk?days=30"]').exists(),
        ).toBe(false);

        const credits = linkByText(wrapper, 'Outstanding credits');

        expect(credits).toBeDefined();
        expect(credits?.text()).toContain('0');
        expect(wrapper.text()).toContain('No changes recorded yet');
        expect(wrapper.text()).toContain('No accounts yet');
    });

    it('shows recent changes, newest accounts and both links', () => {
        const wrapper = mount(Dashboard, { props: dashboard() });

        expect(linkByText(wrapper, 'Audit log')?.attributes('href')).toBe(
            '/admin/audit-log',
        );
        expect(linkByText(wrapper, 'Accounts')?.attributes('href')).toBe(
            '/admin/accounts',
        );

        const text = wrapper.text();

        expect(text).toContain('Recent activity');
        expect(text).toContain('Account suspended');
        expect(text).toContain('Ada Admin');
        expect(text).toContain('Credits expired');
        expect(text).toContain('System');
        expect(text).toContain('Time unknown');
        expect(text).toContain('Ada Lovelace');
        expect(text).toContain('ada@example.test');
        expect(text).toContain('Grace Hopper');
        expect(text).toContain('Suspended');
        expect(text).toContain(
            `Joined ${shortDate('2026-12-10T09:00:00.000000Z')}`,
        );

        // An active account carries no status badge.
        const rows = wrapper.findAll('li');
        const activeRow = rows.find((row) =>
            row.text().includes('Ada Lovelace'),
        );
        const suspendedRow = rows.find((row) =>
            row.text().includes('Grace Hopper'),
        );

        expect(activeRow?.text()).not.toContain('Active');
        expect(suspendedRow?.text()).toContain('Suspended');
    });

    it('offers all seven shortcuts in their own section', () => {
        const wrapper = mount(Dashboard, { props: dashboard() });
        const shortcuts = wrapper.find(
            'section[aria-labelledby="shortcuts-heading"]',
        );
        const links = shortcuts.findAll('a');

        expect(shortcuts.find('h2').text()).toBe('Shortcuts');
        expect(links).toHaveLength(7);

        const expected: [string, string][] = [
            ['Finance', '/admin/finance'],
            ['Subscribers', '/admin/subscribers'],
            ['Accounts', '/admin/accounts'],
            ['Plan management', '/admin/plans'],
            ['AI settings', '/admin/ai-settings'],
            ['Audit log', '/admin/audit-log'],
            ['Database backup', '/settings/backup'],
        ];

        for (const [label, href] of expected) {
            const link = links.find((anchor) => anchor.text().includes(label));

            expect(link, `missing shortcut ${label}`).toBeDefined();
            expect(link?.attributes('href')).toBe(href);
        }
    });

    it('uses an h2 for every section under the h1 page title', () => {
        const wrapper = mount(Dashboard, { props: dashboard() });

        expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual([
            'Finance pulse',
            'Needs attention',
            'Recent activity',
            'Newest accounts',
            'Shortcuts',
        ]);
    });
});
