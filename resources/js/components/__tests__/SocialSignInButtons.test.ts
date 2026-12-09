import { mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import SocialSignInButtons from '@/components/SocialSignInButtons.vue';
import { redirect as socialRedirect } from '@/routes/social';

const social = vi.hoisted(() => ({
    providers: [] as Array<{
        key: string;
        label: string;
        available: boolean;
    }>,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({
        props: {
            social: {
                providers: social.providers,
            },
        },
    }),
}));

let mounted: ReturnType<typeof mount> | undefined;

beforeEach(() => {
    social.providers = [];
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
});

describe('the social sign-in buttons', () => {
    it('renders nothing when no provider is offered', () => {
        mounted = mount(SocialSignInButtons);

        expect(mounted.find('a').exists()).toBe(false);
        expect(mounted.text()).toBe('');
    });

    it('does not offer a provider that cannot start a round trip', () => {
        social.providers = [
            { key: 'google', label: 'Google', available: false },
        ];

        mounted = mount(SocialSignInButtons);

        expect(mounted.find('a').exists()).toBe(false);
        expect(mounted.text()).toBe('');
    });

    it('offers one full-width button per configured provider', () => {
        social.providers = [
            { key: 'google', label: 'Google', available: true },
            { key: 'github', label: 'Github', available: true },
        ];

        mounted = mount(SocialSignInButtons);

        expect(mounted.text()).toContain('or');

        const links = mounted.findAll('a');

        expect(links).toHaveLength(2);
        expect(links[0]?.text()).toBe('Continue with Google');
        expect(links[0]?.attributes('href')).toBe(socialRedirect.url('google'));
        expect(links[1]?.text()).toBe('Continue with Github');
        expect(links[1]?.attributes('href')).toBe(socialRedirect.url('github'));
    });
});
