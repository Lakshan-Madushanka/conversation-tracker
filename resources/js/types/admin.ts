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
