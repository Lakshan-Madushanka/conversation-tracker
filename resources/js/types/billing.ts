/** One plan as the Plans screen offers it. */
export interface BillingPlan {
    value: string;
    label: string;
    /** The price already formatted, such as `$12.00`. */
    price: string;
    credits: number;
    /** What one credit is worth, as a decimal string. */
    credit_value: string;
    /** Whether Stripe has a price id for this plan. */
    configured: boolean;
    /** Whether this is the plan the active subscription is on. */
    current: boolean;
    /** Whether a downgrade to this plan is waiting for renewal. */
    scheduled: boolean;
}

/** The agreement state the Plans and Agreement screens read. */
export interface BillingAgreement {
    version: string;
    accepted: boolean;
}

/** The once-per-account card-free trial. */
export interface BillingTrial {
    available: boolean;
    used: boolean;
    on_trial: boolean;
    ends_at: string | null;
    days: number;
    credits: number;
}

/** The subscription a learner already holds, if any. */
export interface BillingSubscription {
    subscribed: boolean;
    on_trial: boolean;
    on_grace_period: boolean;
    ends_at: string | null;
    current_plan: string | null;
    scheduled_plan: string | null;
}

/** The whole Plans screen payload. */
export interface BillingOverview {
    plans: BillingPlan[];
    agreement: BillingAgreement;
    trial: BillingTrial;
    subscription: BillingSubscription;
    /** Whether Review, Progress and AI are open right now. */
    premium: boolean;
}

/** A short note a redirect left for the next screen. */
export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    /** Whether the learner arrived here because a Premium screen locked. */
    locked?: boolean;
}
