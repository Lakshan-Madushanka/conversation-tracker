import type { LaravelPaginator } from './types';

/**
 * The notice shapes the inbox, the bell and the pinned alerts all read.
 *
 * They mirror `App\Http\Resources\NotificationResource`, which is the single
 * place the payload is shaped, so a surface never reaches into the stored
 * notification JSON itself.
 */

/** The severity a notice is styled by. */
export type NotificationVariant = 'success' | 'warning' | 'error';

/** Where the notice sends the learner when they follow it. */
export interface NotificationAction {
    label: string;
    url: string;
}

/** One billing notice, as every inbox surface receives it. */
export interface BillingNotification {
    id: string;
    /** The stored `BillingEvent` value, such as `payment_failed`. */
    event: string;
    title: string;
    /** The body lines, in the order they read — the same words as the email. */
    lines: string[];
    action: NotificationAction;
    variant: NotificationVariant;
    /** The variant's display name, such as `Warning`. */
    variant_label: string | null;
    /** Whether the notice also pins a top-of-page alert while unread. */
    alert: boolean;
    read: boolean;
    created_at: string | null;
}

/** A filter chip: one variant with how many notices the account holds in it. */
export interface NotificationChip {
    variant: NotificationVariant;
    label: string;
    plural_label: string;
    count: number;
}

/** What the chrome polls to decide whether to ask again. */
export interface NotificationSummary {
    unread_count: number;
    counts: NotificationChip[];
    alerts: BillingNotification[];
}

/** The six newest notices for an open bell. */
export interface NotificationPreview {
    items: BillingNotification[];
}

/** The inbox page props: one page of notices, the chips, and the filter in force. */
export interface NotificationsPage {
    items: LaravelPaginator<BillingNotification>;
    counts: NotificationChip[];
    filters: { variant: NotificationVariant | null };
}
