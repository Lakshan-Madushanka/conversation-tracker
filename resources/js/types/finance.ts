/** Income, outcome and the net between them for one reporting window. */
export interface FinanceTotals {
    trial_credits_used: string;
    trial_ai_cost_dollars: string;
    ai_cost_dollars: string;
    outcome_dollars: string;
    net_dollars: string;
    income_cents: number;
    ai_cost_cents: number;
    platform_charge_cents: number;
    stripe_fee_cents: number;
    refund_cents: number;
    outcome_cents: number;
    net_cents: number;
    trial_ai_cost_cents: number;
}

/** How the finance dashboard groups its selected range. */
export type FinancePeriod = 'day' | 'week' | 'month';

/** The single month chosen for the By day view. */
export interface FinanceDaySelection {
    month: string;
}

/** The inclusive month range chosen for the By week view. */
export interface FinanceWeekSelection {
    from_month: string;
    to_month: string;
}

/** The inclusive year range chosen for the By month view. */
export interface FinanceYearSelection {
    from_year: string;
    to_year: string;
}

/** The normalised picker selection echoed back by the server. */
export type FinanceSelection =
    | FinanceDaySelection
    | FinanceWeekSelection
    | FinanceYearSelection;

/** One point on the dashboard's day, week or month trend. */
export interface FinanceSeriesPoint {
    trial_ai_cost_dollars: string;
    outcome_dollars: string;
    net_dollars: string;
    key: string;
    label: string;
    income_cents: number;
    outcome_cents: number;
    net_cents: number;
    trial_ai_cost_cents: number;
}

/** The subscription measures the dashboard watches alongside the money. */
export interface FinanceSubscriptions {
    mrr_cents: number;
    active_subscribers: number;
    on_trial: number;
    trials_started: number;
    trials_converted: number;
    conversion_rate: number;
    as_of: string;
    history_starts_at: string | null;
}

/** The finance dashboard payload. */
export interface FinanceDashboard {
    currency: string;
    period: FinancePeriod;
    period_label: string;
    trend_label: string;
    selection: FinanceSelection;
    range: { from: string; to: string; label: string };
    totals: FinanceTotals;
    series: FinanceSeriesPoint[];
    subscriptions: FinanceSubscriptions;
}

/** One plan's income against the AI cost its learners generated. */
export interface FinancePlanMargin {
    plan: string;
    label: string;
    income_cents: number;
    ai_cost_cents: number;
    platform_charge_cents: number;
    net_cents: number;
}

/** One AI dimension's platform charge, which is what it earned. */
export interface FinanceUsageMargin {
    label: string;
    ai_cost_cents: number;
    platform_charge_cents: number;
    credits_used: string;
}

export interface FinanceFeatureMargin extends FinanceUsageMargin {
    feature: string;
}

export interface FinanceModelMargin extends FinanceUsageMargin {
    model: string;
    provider: string;
}

export interface FinanceProviderMargin extends FinanceUsageMargin {
    provider: string;
}

/** The margin screen payload: one table per dimension. */
export interface FinanceMargin {
    currency: string;
    trial_ai_cost_cents: number;
    range: { from: string; to: string };
    by_plan: FinancePlanMargin[];
    by_feature: FinanceFeatureMargin[];
    by_model: FinanceModelMargin[];
    by_provider: FinanceProviderMargin[];
}

/** Credit movement and the top-up revenue beside it. */
export interface CreditHealthSummary {
    granted: string;
    used: string;
    expired: string;
    outstanding: string;
    topup_revenue_cents: number;
    topups_sold: number;
    breakage_rate: number;
}

/** The credit health payload. */
export interface CreditHealth {
    currency: string;
    trial_ai_cost_cents: number;
    range: { from: string; to: string };
    summary: CreditHealthSummary;
}

/** A learner whose AI use cost more than they paid. */
export interface NegativeMarginRow {
    user_id: number;
    name: string;
    email: string;
    revenue_cents: number;
    ai_cost_cents: number;
    margin_cents: number;
}

/** A learner whose last day of use jumped above their own ordinary day. */
export interface UsageSpikeRow {
    user_id: number;
    name: string;
    email: string;
    credits_recent: string;
    daily_average: string;
    multiple: number;
}

/** The risk screen payload. */
export interface FinanceRisk {
    currency: string;
    trial_ai_cost_cents: number;
    range: { from: string; to: string };
    negative_margin: NegativeMarginRow[];
    usage_spikes: UsageSpikeRow[];
}

/** One audit row as the viewer shows it. */
export interface AuditLogRow {
    id: number;
    created_at: string | null;
    channel: string | null;
    action: string | null;
    label: string | null;
    actor_type: 'user' | 'admin' | 'system' | 'stripe';
    actor_type_label: string;
    actor: string | null;
    subject: { type: string; id: number | null } | null;
    changes: {
        old: Record<string, unknown>;
        new: Record<string, unknown>;
    };
    properties: Record<string, unknown>;
}

/** The filters the audit viewer keeps in the address. */
export interface AuditLogFilters {
    q: string;
    actor: string | null;
    action: string | null;
    subject: string | null;
    from: string | null;
    to: string | null;
}

/** One option in an audit viewer filter. */
export interface AuditFilterOption {
    value: string;
    label: string;
}

/** An audit action option also names the channel it belongs to. */
export interface AuditActionOption extends AuditFilterOption {
    channel: string;
}

/** One batch of credits the learner held. */
export interface BillingGrant {
    id: number;
    type: string;
    type_label: string;
    credits: string;
    remaining: string;
    expires_at: string;
    created_at: string | null;
}

/** One AI call the learner spent credits on. */
export interface BillingUsageRow {
    id: number;
    feature: string;
    label: string;
    credits: string;
    created_at: string | null;
}

/** One money movement the ledger recorded for the learner. */
export interface BillingPayment {
    id: number;
    type: string;
    type_label: string;
    direction: 'income' | 'outcome';
    amount_cents: number;
    currency: string;
    plan: string | null;
    reference: string | null;
    occurred_at: string;
}

/** The learner's billing and credit history payload. */
export interface BillingHistory {
    currency: string;
    balance: string;
    subscription: {
        plan: string | null;
        scheduled_plan: string | null;
        subscribed: boolean;
        on_trial: boolean;
        trial_ends_at: string | null;
        ends_at: string | null;
        on_grace_period: boolean;
    };
    grants: BillingGrant[];
    usage: BillingUsageRow[];
    payments: BillingPayment[];
    topup: {
        credits: number;
        price_cents: number;
    };
}
