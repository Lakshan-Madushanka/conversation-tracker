import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { useSettingsNav, type NavItem } from '@/lib/navigation';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: inertia.user } } }),
}));

/** The signed-in account the shared page props report. */
const inertia = vi.hoisted(() => ({
    user: null as { role: string } | null,
}));

/** Mounts nothing: a composable only needs an active component instance. */
function navFor(user: { role: string } | null): string[] {
    inertia.user = user;

    const wrapper = mount({
        setup: () => ({ items: useSettingsNav() }),
        template: '<div />',
    });

    return (wrapper.vm.items as NavItem[]).map((item) => item.label);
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
