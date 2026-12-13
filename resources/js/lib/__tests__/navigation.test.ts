import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import {
    useMobileMoreNav,
    useSettingsNav,
    useSidebarNav,
    type NavItem,
} from '@/lib/navigation';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: inertia.user } } }),
}));

/** The signed-in account the shared page props report. */
const inertia = vi.hoisted(() => ({
    user: null as { role: string } | null,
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

describe('the Settings navigation', () => {
    it('offers a learner their own five destinations and no backup', () => {
        expect(navFor({ role: 'learner' })).toEqual([
            'Account',
            'Security',
            'Preferences',
            'Import',
            'Export',
        ]);
    });

    it('adds the whole-database backup for an admin', () => {
        expect(navFor({ role: 'admin' })).toEqual([
            'Account',
            'Security',
            'Preferences',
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
    });

    it('is absent when the page names no account', () => {
        expect(labelsFor(useSidebarNav, null)).not.toContain('Accounts');
        expect(labelsFor(useMobileMoreNav, null)).not.toContain('Accounts');
    });

    it('sits with the AI settings link just before Settings for an admin on both navigations', () => {
        const sidebar = labelsFor(useSidebarNav, { role: 'admin' });
        const more = labelsFor(useMobileMoreNav, { role: 'admin' });

        expect(sidebar).toContain('Accounts');
        expect(more).toContain('Accounts');

        expect(sidebar.indexOf('Accounts')).toBe(
            sidebar.indexOf('AI settings') - 1,
        );
        expect(sidebar.indexOf('AI settings')).toBe(
            sidebar.indexOf('Settings') - 1,
        );
        expect(more.indexOf('Accounts')).toBe(more.indexOf('AI settings') - 1);
        expect(more.indexOf('AI settings')).toBe(more.indexOf('Settings') - 1);
    });
});
