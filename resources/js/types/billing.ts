/** One plan as the Plans screen offers it. */
export interface BillingPlan {
    /** The stable handle the checkout and plan-change calls send. */
    value: string;
    /** The plan card title, as the admin named it. */
    name: string;
    /** The short tagline under the name, if the admin wrote one. */
    label: string | null;
    /** The longer note about who the plan suits, if the admin wrote one. */
    description: string | null;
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
    /** The plan's own selling points, in the order the admin saved them. */
    features: string[];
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
    /** Whether any plan is on sale at all. */
    offered: boolean;
    plans: BillingPlan[];
    /** The benefits every plan shares, in the order the admin saved them. */
    common_features: string[];
    agreement: BillingAgreement;
    trial: BillingTrial;
    subscription: BillingSubscription;
    /** Whether Review, Progress and AI are open right now. */
    premium: boolean;
}

/** A public subscription plan displayed on the guest landing page. */
export interface LandingPlan {
    value: string;
    name: string;
    label: string | null;
    description: string | null;
    price: string;
    price_cents: number;
    credits: number;
    credit_value: string;
    configured: boolean;
    features: string[];
}

/** Hero video and caption asset availability resolved by the server. */
export interface HeroMediaMetadata {
    has_video: boolean;
    desktop_mp4: string | null;
    mobile_mp4: string | null;
    webm: string | null;
    vtt: string;
    poster: string;
}

/** Public catalogue, trial, top-up and media metadata for the landing page. */
export interface LandingCatalogue {
    offered: boolean;
    plans: LandingPlan[];
    common_features: string[];
    trial: {
        days: number;
        credits: number;
    };
    topup: {
        price: string;
        credits: number;
    };
    canonical_url: string;
    hero_media: HeroMediaMetadata;
}

/** A short note a redirect left for the next screen. */
export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    /** Whether the learner arrived here because a Premium screen locked. */
    locked?: boolean;
}
