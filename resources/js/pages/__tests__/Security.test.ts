import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import Security from '@/pages/settings/Security.vue';
import {
    connect as connectSocial,
    disconnect as disconnectSocial,
} from '@/routes/settings/security/social';
import type {
    ActiveSession,
    ConnectedSocialAccount,
    TwoFactorStatus,
} from '@/types';

const inertia = vi.hoisted(() => ({
    providers: [] as Array<{
        key: string;
        label: string;
        available: boolean;
    }>,
    errors: {} as Record<string, string>,
    deletes: [] as string[],
}));

vi.mock('vue-sonner', () => ({
    toast: { success: vi.fn(), error: vi.fn() },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', render: () => null },
    usePage: () => ({
        props: {
            social: {
                providers: inertia.providers,
            },
            errors: inertia.errors,
            throttle: null,
        },
    }),
    router: {
        delete: (url: string): void => {
            inertia.deletes.push(url);
        },
    },
}));

const SESSION: ActiveSession = {
    id: 'session-1',
    device: 'Chrome on Windows',
    ip_address: null,
    last_active_at: '2026-12-07T10:00:00.000000Z',
    is_current: true,
};

const GOOGLE: ConnectedSocialAccount = {
    provider: 'google',
    label: 'Google',
    email: 'aiko@example.com',
};

const TWO_FACTOR_OFF: TwoFactorStatus = {
    enabled: false,
    pending: false,
    recovery_codes_remaining: 0,
};

let mounted: ReturnType<typeof mount> | undefined;

function mountSecurity(
    overrides: Partial<{
        has_password: boolean;
        two_factor: TwoFactorStatus;
        recovery_codes: string[] | null;
        social_accounts: ConnectedSocialAccount[];
        sessions: ActiveSession[];
    }> = {},
): ReturnType<typeof mount> {
    mounted = mount(Security, {
        attachTo: document.body,
        props: {
            has_password: true,
            two_factor: TWO_FACTOR_OFF,
            recovery_codes: null,
            social_accounts: [],
            sessions: [SESSION],
            ...overrides,
        },
    });

    return mounted;
}

function buttonWith(text: string): HTMLButtonElement | undefined {
    return [...document.querySelectorAll<HTMLButtonElement>('button')].find(
        (button) => button.textContent?.trim() === text,
    );
}

beforeEach(() => {
    inertia.providers = [{ key: 'google', label: 'Google', available: true }];
    inertia.errors = {};
    inertia.deletes.length = 0;
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
});

describe('the connected accounts card', () => {
    it('shows a connected provider with its address and a way to disconnect', () => {
        const wrapper = mountSecurity({ social_accounts: [GOOGLE] });

        expect(wrapper.text()).toContain('Google');
        expect(wrapper.text()).toContain('aiko@example.com');
        expect(wrapper.text()).toContain('Disconnect');
        expect(wrapper.text()).not.toContain(
            "You'll be asked for your password.",
        );
    });

    it('offers to connect a provider that is not connected yet', () => {
        const wrapper = mountSecurity();

        expect(wrapper.text()).toContain('Not connected');
        expect(wrapper.text()).toContain('Connect Google');
        expect(wrapper.text()).toContain("You'll be asked for your password.");

        const link = wrapper
            .findAll('a')
            .find((anchor) => anchor.text().includes('Connect Google'));

        expect(link?.attributes('href')).toBe(connectSocial.url('google'));
    });

    it('does not offer to connect a provider that cannot be used', () => {
        inertia.providers = [
            { key: 'google', label: 'Google', available: false },
        ];

        const wrapper = mountSecurity();

        expect(wrapper.text()).toContain('Not available right now.');
        expect(wrapper.text()).not.toContain('Connect Google');
    });

    it('still lets a learner disconnect a provider that is no longer usable', () => {
        inertia.providers = [
            { key: 'google', label: 'Google', available: false },
        ];

        const wrapper = mountSecurity({ social_accounts: [GOOGLE] });

        expect(wrapper.text()).toContain('aiko@example.com');
        expect(wrapper.text()).toContain('Disconnect');
    });

    it('shows the calm refusal when the last sign-in method cannot go', () => {
        inertia.errors = {
            provider:
                'Set a password before disconnecting Google. It is the only way you can sign in.',
        };

        const wrapper = mountSecurity({ social_accounts: [GOOGLE] });

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'Set a password before disconnecting Google.',
        );
    });

    it('disconnects only after the danger dialog is confirmed', async () => {
        mountSecurity({ social_accounts: [GOOGLE] });

        buttonWith('Disconnect')?.click();
        await flushPromises();

        expect(document.body.textContent).toContain('Disconnect Google?');

        buttonWith('Disconnect Google')?.click();
        await flushPromises();

        expect(inertia.deletes).toEqual([disconnectSocial.url('google')]);
    });
});

describe('the password card', () => {
    it('asks for the current password when one already exists', () => {
        const wrapper = mountSecurity({ has_password: true });

        expect(wrapper.text()).toContain('Change password');
        expect(wrapper.find('#current-password').exists()).toBe(true);
        expect(wrapper.text()).not.toContain('Add a password');
    });

    it('offers to add a first password for a social-only account', () => {
        const wrapper = mountSecurity({
            has_password: false,
            social_accounts: [GOOGLE],
        });

        expect(wrapper.text()).toContain('Add a password');
        expect(wrapper.text()).toContain('Add password');
        expect(wrapper.text()).not.toContain('Change password');
        expect(wrapper.find('#current-password').exists()).toBe(false);
        expect(wrapper.find('#first-password').exists()).toBe(true);
        expect(wrapper.find('#first-password-confirmation').exists()).toBe(
            true,
        );
    });
});

describe('the two-factor card', () => {
    it('offers setup while two-factor is off', () => {
        const wrapper = mountSecurity();

        expect(wrapper.text()).toContain('Two-factor authentication');
        expect(wrapper.text()).toContain('Set up two-factor');
        expect(wrapper.text()).toContain('Off');
    });

    it('shows the enabled state and its management actions', () => {
        const wrapper = mountSecurity({
            two_factor: {
                enabled: true,
                pending: false,
                recovery_codes_remaining: 8,
            },
        });

        expect(wrapper.text()).toContain('On');
        expect(wrapper.text()).toContain('8 recovery codes left.');
        expect(wrapper.text()).toContain('Regenerate recovery codes');
        expect(wrapper.text()).toContain('Turn off');
        expect(wrapper.text()).not.toContain('Set up two-factor');
    });

    it('opens the flashed recovery codes in a dialog with a copy button', async () => {
        mountSecurity({
            two_factor: {
                enabled: true,
                pending: false,
                recovery_codes_remaining: 8,
            },
            recovery_codes: ['AAAAA-AAAAA', 'BBBBB-BBBBB'],
        });
        await flushPromises();

        expect(document.body.textContent).toContain('Save your recovery codes');
        expect(document.body.textContent).toContain('AAAAA-AAAAA');
        expect(document.body.textContent).toContain('BBBBB-BBBBB');
        expect(buttonWith('Copy codes')).toBeDefined();
    });

    it('keeps the codes reachable after the dialog is closed', async () => {
        const wrapper = mountSecurity({
            two_factor: {
                enabled: true,
                pending: false,
                recovery_codes_remaining: 8,
            },
            recovery_codes: ['AAAAA-AAAAA', 'BBBBB-BBBBB'],
        });
        await flushPromises();

        buttonWith('I’ve saved my codes')?.click();
        await flushPromises();

        expect(wrapper.text()).toContain('Show recovery codes');
        expect(document.body.textContent).not.toContain('AAAAA-AAAAA');

        buttonWith('Show recovery codes')?.click();
        await flushPromises();

        expect(document.body.textContent).toContain('AAAAA-AAAAA');
    });

    it('offers to continue a pending setup', () => {
        const wrapper = mountSecurity({
            two_factor: {
                enabled: false,
                pending: true,
                recovery_codes_remaining: 0,
            },
        });

        expect(wrapper.text()).toContain('Setup in progress');
        expect(wrapper.text()).toContain('Continue setup');
    });
});
