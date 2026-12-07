export interface AccountProfile {
    name: string;
    email: string;
    pending_email: string | null;
    deletion_scheduled_for: string | null;
}

export interface AccountDeletionRules {
    grace_days: number;
    confirmation_word: string;
}

export interface ConnectedSocialAccount {
    provider: string;
    label: string;
    email: string | null;
}

export interface ActiveSession {
    id: string;
    device: string;
    ip_address: string | null;
    last_active_at: string;
    is_current: boolean;
}

/** Whether two-factor is on or still waiting for its first code. */
export interface TwoFactorStatus {
    enabled: boolean;
    pending: boolean;
    recovery_codes_remaining: number;
}
