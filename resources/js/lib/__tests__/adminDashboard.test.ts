import { describe, expect, it } from 'vitest';
import {
    attentionAlerts,
    attentionIsClear,
    outstandingCreditsHref,
} from '@/lib/adminDashboard';
import type { AdminDashboardAttention } from '@/types';

function attention(
    overrides: Partial<AdminDashboardAttention> = {},
): AdminDashboardAttention {
    return {
        past_due: 0,
        grace: 0,
        net_negative: 0,
        negative_margin: 0,
        outstanding_credits: '0.000000',
        ...overrides,
    };
}

describe('attentionAlerts', () => {
    it('maps each non-zero count to its label and filtered screen', () => {
        const alerts = attentionAlerts(
            attention({
                past_due: 2,
                grace: 1,
                net_negative: 3,
                negative_margin: 4,
            }),
        );

        expect(alerts).toEqual([
            {
                key: 'past_due',
                label: 'Past-due subscribers',
                count: 2,
                href: '/admin/subscribers?status=past_due',
            },
            {
                key: 'grace',
                label: 'Canceled with access (grace)',
                count: 1,
                href: '/admin/subscribers?status=grace',
            },
            {
                key: 'net_negative',
                label: 'Net-negative subscribers · last 30 days',
                count: 3,
                href: '/admin/subscribers?status=all&period=last30&net_negative=1',
            },
            {
                key: 'negative_margin',
                label: 'Negative-margin accounts · last 30 days',
                count: 4,
                href: '/admin/finance/risk?days=30',
            },
        ]);
    });

    it('drops zero counts while keeping the rest in order', () => {
        const alerts = attentionAlerts(
            attention({ grace: 1, negative_margin: 5 }),
        );

        expect(alerts.map((alert) => alert.key)).toEqual([
            'grace',
            'negative_margin',
        ]);
    });

    it('shows nothing when every alert is zero', () => {
        expect(attentionAlerts(attention())).toEqual([]);
    });
});

describe('attentionIsClear', () => {
    it('is true only when all four alerts are zero', () => {
        expect(attentionIsClear(attention())).toBe(true);
        expect(attentionIsClear(attention({ past_due: 1 }))).toBe(false);
        expect(attentionIsClear(attention({ grace: 1 }))).toBe(false);
        expect(attentionIsClear(attention({ net_negative: 1 }))).toBe(false);
        expect(attentionIsClear(attention({ negative_margin: 1 }))).toBe(false);
        expect(attentionIsClear(attention({ outstanding_credits: '25' }))).toBe(
            true,
        );
    });
});

describe('outstandingCreditsHref', () => {
    it('opens the credit health report for 30 days', () => {
        expect(outstandingCreditsHref()).toBe(
            '/admin/finance/credit-health?days=30',
        );
    });
});
