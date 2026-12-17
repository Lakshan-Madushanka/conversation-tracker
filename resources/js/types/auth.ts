/** What an account may do, as `App\Enums\UserRole` serialises it. */
export type UserRole = 'learner' | 'admin';

export type DevLoginAccount = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    role_label: string;
};

export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    role: UserRole;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User | null;
};
