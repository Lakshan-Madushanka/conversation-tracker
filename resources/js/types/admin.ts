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
    stripe_price_id: string | null;
    /** Whether Stripe has a price id, so the plan can actually be bought. */
    configured: boolean;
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
