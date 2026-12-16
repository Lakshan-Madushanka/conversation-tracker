import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import {
    mobilePrimaryNav,
    useActiveHref,
    useMobileMoreNav,
    useMobileMoreNavSections,
    useSettingsNav,
    useSidebarNav,
    useSidebarNavSections,
    type NavItem,
    type NavSection,
} from '@/lib/navigation';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({
        url: inertia.url,
        props: { auth: { user: inertia.user }, premium: inertia.premium },
    }),
}));

/** The signed-in account and premium state the shared page props report. */
const inertia = vi.hoisted(() => ({
    url: '/',
    user: null as { role: string } | null,
    premium: undefined as { offered?: boolean } | undefined,
}));

/** Mounts nothing: a composable only needs an active component instance. */
function labelsFor(
    useNav: () => { value: NavItem[] },
    user: { role: string } | null,
): string[] {
    inertia.user = user;

    const wrapper = mount({
        setup: () => ({ items: useNav() }),
        template: '<div />',
    });

    return (wrapper.vm.items as NavItem[]).map((item) => item.label);
}

function navFor(user: { role: string } | null): string[] {
    return labelsFor(useSettingsNav, user);
}

/** Same reach as labelsFor, returning the resolved hrefs instead of the labels. */
function hrefsFor(
    useNav: () => { value: NavItem[] },
    user: { role: string } | null,
): string[] {
    inertia.user = user;

    const wrapper = mount({
        setup: () => ({ items: useNav() }),
        template: '<div />',
    });

    return (wrapper.vm.items as NavItem[]).map((item) => item.href);
}

/** Runs a sectioned nav composable inside a mounted setup and returns sections. */
function sectionsFor(
    useNav: () => { value: NavSection[] },
    user: { role: string } | null,
): NavSection[] {
    inertia.user = user;

    const wrapper = mount({
        setup: () => ({ sections: useNav() }),
        template: '<div />',
    });

    return wrapper.vm.sections as NavSection[];
}

/** Calls activeWithin with the page sitting at one URL. */
function activeFor(hrefs: readonly string[], url: string): string {
    inertia.url = url;

    let active = '';

    mount({
        setup: () => {
            const { activeWithin } = useActiveHref();
            active = activeWithin(hrefs);

            return {};
        },
        template: '<div />',
    });

    return active;
}

describe('the Settings navigation', () => {
    it('offers a learner their own six destinations and no backup', () => {
        expect(navFor({ role: 'learner' })).toEqual([
            'Account',
            'Security',
            'Preferences',
            'Billing',
            'Import',
            'Export',
        ]);
    });

    it('adds the whole-database backup for an admin', () => {
        expect(navFor({ role: 'admin' })).toEqual([
            'Account',
            'Security',
            'Preferences',
            'Billing',
            'Import',
            'Export',
            'Backup',
        ]);
    });

    it('offers no backup to a page that names no account', () => {
        expect(navFor(null)).not.toContain('Backup');
    });
});

describe('the admin account list link', () => {
    it('is absent from a learner’s sidebar and More sheet', () => {
        const sidebar = labelsFor(useSidebarNav, { role: 'learner' });
        const more = labelsFor(useMobileMoreNav, { role: 'learner' });

        expect(sidebar).not.toContain('Accounts');
        expect(more).not.toContain('Accounts');
        expect(sidebar).not.toContain('AI settings');
        expect(more).not.toContain('AI settings');
        expect(sidebar).not.toContain('Plan management');
        expect(more).not.toContain('Plan management');
    });

    it('is absent when the page names no account', () => {
        expect(labelsFor(useSidebarNav, null)).not.toContain('Accounts');
        expect(labelsFor(useMobileMoreNav, null)).not.toContain('Accounts');
    });

    it('sits with the other admin links just before Settings for an admin on both navigations', () => {
        const sidebar = labelsFor(useSidebarNav, { role: 'admin' });
        const more = labelsFor(useMobileMoreNav, { role: 'admin' });

        expect(sidebar).toContain('Accounts');
        expect(more).toContain('Accounts');
        expect(sidebar).toContain('Plan management');
        expect(more).toContain('Plan management');

        expect(sidebar.indexOf('Accounts')).toBe(
            sidebar.indexOf('AI settings') - 1,
        );
        expect(sidebar.indexOf('AI settings')).toBe(
            sidebar.indexOf('Plan management') - 1,
        );
        expect(sidebar.indexOf('Audit log')).toBe(
            sidebar.indexOf('Settings') - 1,
        );
        expect(more.indexOf('Accounts')).toBe(more.indexOf('AI settings') - 1);
        expect(more.indexOf('Audit log')).toBe(more.indexOf('Settings') - 1);
    });
});

describe('the Admin navigation group', () => {
    const adminLabels = [
        'Overview',
        'Accounts',
        'AI settings',
        'Plan management',
        'Finance',
        'Subscribers',
        'Audit log',
    ];

    it('groups the seven admin screens under an Admin heading for an admin', () => {
        const sidebar = sectionsFor(useSidebarNavSections, { role: 'admin' });
        const more = sectionsFor(useMobileMoreNavSections, { role: 'admin' });

        for (const sections of [sidebar, more]) {
            const admin = sections.find(
                (section) => section.heading === 'Admin',
            );

            expect(admin).toBeDefined();
            expect(admin?.items.map((item) => item.label)).toEqual(adminLabels);
            expect(admin?.items.map((item) => item.href)).toEqual([
                '/admin',
                '/admin/accounts',
                '/admin/ai-settings',
                '/admin/plans',
                '/admin/finance',
                '/admin/subscribers',
                '/admin/audit-log',
            ]);
        }

        expect(sidebar.map((section) => section.heading)).toEqual([
            undefined,
            'Admin',
            undefined,
        ]);
        expect(more.map((section) => section.heading)).toEqual([
            undefined,
            'Admin',
            undefined,
        ]);
    });

    it('shows no Admin heading and no admin links to a learner', () => {
        const sidebar = sectionsFor(useSidebarNavSections, {
            role: 'learner',
        });
        const more = sectionsFor(useMobileMoreNavSections, {
            role: 'learner',
        });

        for (const sections of [sidebar, more]) {
            expect(sections).toHaveLength(1);
            expect(sections[0].heading).toBeUndefined();
            expect(sections[0].items.map((item) => item.label)).not.toContain(
                'Overview',
            );
        }
    });

    it('highlights only the most specific matching admin link', () => {
        const admin = sectionsFor(useSidebarNavSections, {
            role: 'admin',
        }).find((section) => section.heading === 'Admin');
        const hrefs = admin?.items.map((item) => item.href) ?? [];

        expect(activeFor(hrefs, '/admin')).toBe('/admin');
        expect(activeFor(hrefs, '/admin/accounts')).toBe('/admin/accounts');
        expect(activeFor(hrefs, '/admin/finance')).toBe('/admin/finance');
        expect(activeFor(hrefs, '/admin/finance/risk')).toBe('/admin/finance');
        expect(activeFor(hrefs, '/admin/subscribers')).toBe(
            '/admin/subscribers',
        );
        expect(activeFor(hrefs, '/admin/audit-log')).toBe('/admin/audit-log');

        // A learner page is never highlighted as an admin link.
        expect(activeFor(hrefs, '/settings')).toBe('');
    });
});

describe('the Plans link while nothing is on sale', () => {
    it('is hidden from every learner navigation', () => {
        inertia.premium = { offered: false };

        expect(labelsFor(useSidebarNav, { role: 'learner' })).not.toContain(
            'Plans',
        );
        expect(labelsFor(useMobileMoreNav, { role: 'learner' })).not.toContain(
            'Plans',
        );
    });

    it('stays for an admin, who can still open and manage the catalogue', () => {
        inertia.premium = { offered: false };

        expect(labelsFor(useSidebarNav, { role: 'admin' })).toContain('Plans');
        expect(labelsFor(useMobileMoreNav, { role: 'admin' })).toContain(
            'Plans',
        );
    });

    it('returns when a plan is on sale', () => {
        inertia.premium = { offered: true };

        expect(labelsFor(useSidebarNav, { role: 'learner' })).toContain(
            'Plans',
        );
    });
});

describe('the Notifications link', () => {
    it('reaches the inbox from the sidebar just before Settings', () => {
        const labels = labelsFor(useSidebarNav, { role: 'learner' });
        const hrefs = hrefsFor(useSidebarNav, { role: 'learner' });

        expect(labels.indexOf('Notifications')).toBe(
            labels.indexOf('Settings') - 1,
        );
        expect(hrefs[labels.indexOf('Notifications')]).toBe('/notifications');
    });

    it('reaches the inbox from the mobile More sheet as well', () => {
        const labels = labelsFor(useMobileMoreNav, { role: 'learner' });
        const hrefs = hrefsFor(useMobileMoreNav, { role: 'learner' });

        expect(labels.indexOf('Notifications')).toBe(
            labels.indexOf('Settings') - 1,
        );
        expect(hrefs[labels.indexOf('Notifications')]).toBe('/notifications');
    });

    it('stays off the mobile bottom bar, which keeps its four destinations', () => {
        expect(mobilePrimaryNav.map((item) => item.label)).toEqual([
            'Home',
            'New session',
            'Review',
            'Library',
        ]);
    });

    it('is the highlighted destination while the inbox is open, filtered or not', () => {
        const hrefs = hrefsFor(useSidebarNav, { role: 'learner' });

        expect(activeFor(hrefs, '/notifications')).toBe('/notifications');
        expect(activeFor(hrefs, '/notifications?variant=error')).toBe(
            '/notifications',
        );
        // The neighbouring entries keep their own highlight.
        expect(activeFor(hrefs, '/settings')).toBe('/settings');
    });
});
