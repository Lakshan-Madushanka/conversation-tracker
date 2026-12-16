import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import AppSidebar from '@/components/AppSidebar.vue';
import { useSidebar } from '@/composables/useSidebar';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({
        url: inertia.url,
        props: { auth: { user: inertia.user }, premium: inertia.premium },
    }),
}));

const inertia = vi.hoisted(() => ({
    url: '/admin',
    user: { role: 'admin' } as { role: string } | null,
    premium: { offered: true },
}));

function mountSidebar(collapsedState: boolean, url = '/admin') {
    inertia.url = url;
    inertia.user = { role: 'admin' };
    useSidebar().setCollapsed(collapsedState);

    return mount(AppSidebar, {
        global: {
            stubs: {
                AppLogo: true,
                NotificationBell: true,
                ThemeToggle: true,
                UserMenu: true,
            },
        },
    });
}

function sidebarLink(wrapper: ReturnType<typeof mount>, href: string) {
    return wrapper.find(`aside nav a[href="${href}"]`);
}

afterEach(() => {
    useSidebar().setCollapsed(false);
});

describe('the sidebar Admin group', () => {
    it('shows the Admin heading and its seven links when expanded', () => {
        const wrapper = mountSidebar(false);

        const headings = wrapper
            .findAll('aside nav p')
            .map((heading) => heading.text());

        expect(headings).toContain('Admin');
        expect(sidebarLink(wrapper, '/admin').text()).toContain('Overview');
        expect(sidebarLink(wrapper, '/admin/accounts').text()).toContain(
            'Accounts',
        );

        // Expanded links read their visible label; no duplicate aria-label.
        expect(
            sidebarLink(wrapper, '/admin/accounts').attributes('aria-label'),
        ).toBeUndefined();
    });

    it('shows a separator and icon-only links with accessible names when collapsed', () => {
        const wrapper = mountSidebar(true);

        // The heading is screen-reader text, with no visible paragraph.
        expect(wrapper.findAll('aside nav p')).toHaveLength(0);
        expect(wrapper.find('aside nav .sr-only').text()).toBe('Admin');
        expect(wrapper.find('aside nav .border-t').exists()).toBe(true);

        const accounts = sidebarLink(wrapper, '/admin/accounts');

        expect(accounts.attributes('aria-label')).toBe('Accounts');
        expect(accounts.attributes('title')).toBe('Accounts');
        expect(accounts.text()).toBe('');
    });

    it('marks only the most specific matching admin link as current', () => {
        const accounts = mountSidebar(false, '/admin/accounts');
        const accountsLink = sidebarLink(accounts, '/admin/accounts');
        const overviewLink = sidebarLink(accounts, '/admin');

        expect(accountsLink.attributes('aria-current')).toBe('page');
        expect(overviewLink.attributes('aria-current')).toBeUndefined();

        const risk = mountSidebar(false, '/admin/finance/risk');

        expect(
            sidebarLink(risk, '/admin/finance').attributes('aria-current'),
        ).toBe('page');
        expect(
            sidebarLink(risk, '/admin').attributes('aria-current'),
        ).toBeUndefined();
    });
});
