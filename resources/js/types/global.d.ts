import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            turnstile: {
                site_key: string | null;
            };
            social: {
                providers: Array<{
                    key: string;
                    label: string;
                    available: boolean;
                }>;
            };
            sidebarOpen: boolean;
            /** Whether any subscription plan is on sale. */
            premium: {
                offered: boolean;
                active: boolean;
            };
            read_aloud: {
                voice_id: string | null;
                rate: number;
            } | null;
            throttle: {
                seconds: number;
                field: string | null;
                message: string;
            } | null;
            errors: Record<string, string>;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
