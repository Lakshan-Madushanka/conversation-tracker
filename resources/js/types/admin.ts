/**
 * One account on the admin list: its identity and status, and nothing about
 * what it holds.
 */
export interface AdminAccountRow {
    id: number;
    name: string;
    email: string;
    role: 'learner' | 'admin';
    role_label: string;
    verified: boolean;
    status: 'active' | 'suspended' | 'pending_deletion';
    status_label: string;
    created_at: string | null;
    last_sign_in_at: string | null;
}

/** The search, role and status the admin list is narrowed by. */
export interface AdminAccountFilters {
    q: string;
    role: 'learner' | 'admin' | null;
    status: 'all' | 'active' | 'suspended' | 'pending_deletion';
}

/** One plan as the admin Plans screen shows it. */
export interface AdminPlanRow {
    id: number;
    /** The stable handle shown to the admin and sent to the update routes. */
    slug: string;
    name: string;
    label: string | null;
    /** The price already formatted, such as `$12.00`. */
    price: string;
    price_cents: number;
    credits: number;
    credit_value: string;
    description: string | null;
    /** Whether Stripe has a price id, so the plan can actually be bought. */
    configured: boolean;
    /** Where the plan's Stripe price sync stands right now. */
    sync_state: 'unconfigured' | 'synced' | 'pending' | 'failed';
    /** Subscribers still renewing on a superseded price. */
    pending_price_moves: number;
    is_active: boolean;
    /** Subscriptions still paying for this plan right now. */
    subscribers: number;
    /** Whether the seven-day renewal window allows an edit today. */
    editable: boolean;
    features: string[];
}

/** The whole admin Plans screen payload. */
export interface AdminPlansOverview {
    plans: AdminPlanRow[];
    /** The shared benefits, in the order the admin saved them. */
    commonFeatures: string[];
    /** Whether any plan is on sale, which is what keeps Premium open. */
    offered: boolean;
}

/** One account on the subscribers directory: identity and billing only. */
export interface AdminSubscriberRow {
    id: number;
    name: string;
    email: string;
    status: 'trial' | 'active' | 'past_due' | 'grace' | 'ended';
    status_label: string;
    payment_issue: boolean;
    plan_slug: string | null;
    plan_name: string | null;
    /** The slug a downgrade or switch is queued on, if any. */
    scheduled_plan: string | null;
    scheduled_plan_name: string | null;
    subscribed_at: string | null;
    duration_label: string | null;
    trial_ends_at: string | null;
    ends_at: string | null;
    period_end_at: string | null;
    gross_cents: number;
    refund_cents: number;
    fee_cents: number;
    net_cents: number;
    outcome_cost: string;
    last_paid_at: string | null;
    last_paid_cents: number | null;
    credit_balance: string;
    last_ai_at: string | null;
}

/** The search, status, plan, dates, triage and sort of the directory URL. */
export interface AdminSubscriberFilters {
    q: string;
    status:
        | 'current'
        | 'trial'
        | 'active'
        | 'past_due'
        | 'grace'
        | 'ended'
        | 'all';
    plan: string | null;
    period:
        | 'all'
        | 'week'
        | 'month'
        | 'quarter'
        | 'year'
        | 'last30'
        | 'last90'
        | 'custom';
    from: string | null;
    to: string | null;
    duration: 'any' | 'lt1m' | '1to3m' | '3to6m' | '6to12m' | 'gt12m';
    has_income: boolean;
    net_negative: boolean;
    has_refund: boolean;
    sort:
        | 'newest'
        | 'oldest'
        | 'income_high'
        | 'income_low'
        | 'outcome_high'
        | 'outcome_low'
        | 'ending_soon'
        | 'recent_ai';
}

/** One value/label pair the directory's filter controls offer. */
export interface SubscriberFilterOption {
    value: string;
    label: string;
}

/** The summary cards shown above the directory. */
export interface AdminSubscribersSummary {
    current: number;
    on_trial: number;
    ended: number;
    mrr_cents: number;
    period_income_cents: number;
    period_net_cents: number;
    period_outcome_cost: string;
    net_negative: number;
    plans: { slug: string; name: string; members: number }[];
}

/** The shared reporting window the overview's figures cover. */
export interface AdminDashboardWindow {
    period: string;
    label: string;
    from: string;
    to: string;
}

/** The finance pulse: subscription measures plus the nightly statement. */
export interface AdminDashboardFinance {
    mrr_cents: number;
    active_subscribers: number;
    on_trial: number;
    income_cents: number;
    net_cents: number;
}

/** The counts behind the attention queue. */
export interface AdminDashboardAttention {
    past_due: number;
    grace: number;
    net_negative: number;
    negative_margin: number;
    /** The live spendable balance as a decimal string. */
    outstanding_credits: string;
}

/** One audit change event on the activity feed. */
export interface AdminDashboardActivity {
    id: number;
    label: string;
    actor: string;
    created_at: string | null;
}

/** The whole admin overview payload: metadata only, no learning facts. */
export interface AdminDashboard {
    currency: string;
    window: AdminDashboardWindow;
    finance: AdminDashboardFinance;
    attention: AdminDashboardAttention;
    activity: AdminDashboardActivity[];
    newest_accounts: AdminAccountRow[];
}

/** The whole subscriber detail dialog payload. */
export interface SubscriberDetail {
    id: number;
    name: string;
    email: string;
    created_at: string | null;
    status: AdminSubscriberRow['status'];
    status_label: string;
    plan: { slug: string; name: string } | null;
    scheduled_plan: { slug: string; name: string } | null;
    trial: {
        used_at: string | null;
        ends_at: string | null;
        running: boolean;
    };
    lifetime: {
        gross_cents: number;
        refund_cents: number;
        fee_cents: number;
        net_cents: number;
    };
    credit_balance: string;
    subscriptions: {
        id: number;
        stripe_status: string;
        plan: { slug: string; name: string } | null;
        trial_ends_at: string | null;
        ends_at: string | null;
        started_at: string | null;
    }[];
    transactions: {
        id: number;
        type: string;
        type_label: string;
        direction: 'income' | 'outcome';
        amount_cents: number;
        plan: string | null;
        stripe_ref: string | null;
        occurred_at: string;
    }[];
    grants: {
        id: number;
        type: string;
        type_label: string;
        credits: string;
        credits_remaining: string;
        expires_at: string;
    }[];
}
