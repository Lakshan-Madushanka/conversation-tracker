import {
    creditHealth as financeCreditHealth,
    risk as financeRisk,
} from '@/routes/admin/finance';
import { index as subscribersIndex } from '@/routes/admin/subscribers';
import type { AdminDashboardAttention } from '@/types';

export type AttentionAlertKey =
    | 'past_due'
    | 'grace'
    | 'net_negative'
    | 'negative_margin';

export interface AttentionAlert {
    key: AttentionAlertKey;
    label: string;
    count: number;
    href: string;
}

/**
 * The four alert rows the attention queue can show, in order, with the
 * filtered screen each one opens. Zero counts are left out so the page only
 * ever renders rows that need a look.
 */
export function attentionAlerts(
    attention: AdminDashboardAttention,
): AttentionAlert[] {
    const rows: AttentionAlert[] = [
        {
            key: 'past_due',
            label: 'Past-due subscribers',
            count: attention.past_due,
            href: subscribersIndex.url({ query: { status: 'past_due' } }),
        },
        {
            key: 'grace',
            label: 'Canceled with access (grace)',
            count: attention.grace,
            href: subscribersIndex.url({ query: { status: 'grace' } }),
        },
        {
            key: 'net_negative',
            label: 'Net-negative subscribers · last 30 days',
            count: attention.net_negative,
            href: subscribersIndex.url({
                query: {
                    status: 'all',
                    period: 'last30',
                    net_negative: 1,
                },
            }),
        },
        {
            key: 'negative_margin',
            label: 'Negative-margin accounts · last 30 days',
            count: attention.negative_margin,
            href: financeRisk.url({ query: { days: 30 } }),
        },
    ];

    return rows.filter((row) => row.count > 0);
}

/** Whether any alert needs a look; when false the queue shows all-clear. */
export function attentionIsClear(attention: AdminDashboardAttention): boolean {
    return attentionAlerts(attention).length === 0;
}

/** The outstanding-credits row's link: the credit health report for 30 days. */
export function outstandingCreditsHref(): string {
    return financeCreditHealth.url({ query: { days: 30 } });
}
