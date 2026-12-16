import type { Component } from 'vue';
import { computed, type ComputedRef } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    BanknoteIcon,
    BellIcon,
    BookOpenIcon,
    ChartLineIcon,
    CreditCardIcon,
    CpuIcon,
    DatabaseBackupIcon,
    DownloadIcon,
    GraduationCapIcon,
    GaugeIcon,
    HouseIcon,
    LayersIcon,
    LibraryIcon,
    ReceiptTextIcon,
    ScrollTextIcon,
    SettingsIcon,
    ShieldCheckIcon,
    SparklesIcon,
    SquarePenIcon,
    UploadIcon,
    UserCheckIcon,
    UserIcon,
    UsersIcon,
} from '@lucide/vue';
import { home } from '@/routes';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as adminAccountsIndex } from '@/routes/admin/accounts';
import { index as adminAiSettingsIndex } from '@/routes/admin/aiSettings';
import { index as adminAuditLogIndex } from '@/routes/admin/auditLog';
import { index as adminFinanceIndex } from '@/routes/admin/finance';
import { index as adminPlansIndex } from '@/routes/admin/plans';
import { index as adminSubscribersIndex } from '@/routes/admin/subscribers';
import { index as collectionsIndex } from '@/routes/collections';
import { index as notebooksIndex } from '@/routes/notebooks';
import { index as notificationsIndex } from '@/routes/notifications';
import { index as plansIndex } from '@/routes/plans';
import { index as progressIndex } from '@/routes/progress';
import { index as reviewIndex } from '@/routes/review';
import {
    create as sessionsCreate,
    index as sessionsIndex,
} from '@/routes/sessions';
import {
    account as settingsAccount,
    backup as settingsBackup,
    billing as settingsBilling,
    exportMethod as settingsExport,
    importMethod as settingsImport,
    index as settingsIndex,
    security as settingsSecurity,
} from '@/routes/settings';

export interface NavItem {
    label: string;
    /** Shorter wording used by the mobile bottom bar, where width is tight. */
    shortLabel?: string;
    href: string;
    icon: Component;
}

/** A group of nav items, with an optional heading shown above them. */
export interface NavSection {
    heading?: string;
    items: NavItem[];
}

/** Order shown in the desktop / tablet sidebar. */
export const sidebarNav: NavItem[] = [
    { label: 'Home', href: home.url(), icon: HouseIcon },
    {
        label: 'New session',
        shortLabel: 'New',
        href: sessionsCreate.url(),
        icon: SquarePenIcon,
    },
    { label: 'Library', href: sessionsIndex.url(), icon: LibraryIcon },
    {
        label: 'Collections',
        href: collectionsIndex.url(),
        icon: LayersIcon,
    },
    { label: 'Notebooks', href: notebooksIndex.url(), icon: BookOpenIcon },
    { label: 'Review', href: reviewIndex.url(), icon: GraduationCapIcon },
    { label: 'Progress', href: progressIndex.url(), icon: ChartLineIcon },
    {
        label: 'Notifications',
        href: notificationsIndex.url(),
        icon: BellIcon,
    },
    { label: 'Settings', href: settingsIndex.url(), icon: SettingsIcon },
    { label: 'Plans', href: plansIndex.url(), icon: SparklesIcon },
];

/** The four destinations always visible on the mobile bottom bar. */
export const mobilePrimaryNav: NavItem[] = [
    sidebarNav[0],
    sidebarNav[1],
    sidebarNav[5],
    sidebarNav[2],
];

/** The destinations tucked behind the mobile "More" sheet. */
export const mobileMoreNav: NavItem[] = [
    sidebarNav[3],
    sidebarNav[4],
    sidebarNav[6],
    sidebarNav[7],
    sidebarNav[8],
    sidebarNav[9],
];

export const settingsNav: NavItem[] = [
    { label: 'Account', href: settingsAccount.url(), icon: UserIcon },
    { label: 'Security', href: settingsSecurity.url(), icon: ShieldCheckIcon },
    { label: 'Preferences', href: settingsIndex.url(), icon: SettingsIcon },
    { label: 'Billing', href: settingsBilling.url(), icon: ReceiptTextIcon },
    { label: 'Import', href: settingsImport.url(), icon: UploadIcon },
    { label: 'Export', href: settingsExport.url(), icon: DownloadIcon },
];

/** The whole-database backup, which belongs to an admin rather than a learner. */
const adminSettingsNav: NavItem[] = [
    { label: 'Backup', href: settingsBackup.url(), icon: DatabaseBackupIcon },
];

/** The account list, which reaches every account and is admin-only. */
const adminAccountsNav: NavItem = {
    label: 'Accounts',
    href: adminAccountsIndex.url(),
    icon: UsersIcon,
};

/** The AI model and pricing screen, which is admin-only. */
const adminAiSettingsNav: NavItem = {
    label: 'AI settings',
    href: adminAiSettingsIndex.url(),
    icon: CpuIcon,
};

/** The plan catalogue screen, which stays reachable whether or not Premium is on sale. */
const adminPlansNav: NavItem = {
    label: 'Plan management',
    href: adminPlansIndex.url(),
    icon: CreditCardIcon,
};

/** The finance dashboard, which reads the installation's money. */
const adminFinanceNav: NavItem = {
    label: 'Finance',
    href: adminFinanceIndex.url(),
    icon: BanknoteIcon,
};

/** The subscribers directory, which reads billing and identity only. */
const adminSubscribersNav: NavItem = {
    label: 'Subscribers',
    href: adminSubscribersIndex.url(),
    icon: UserCheckIcon,
};

/** The append-only audit viewer, which is admin-only. */
const adminAuditLogNav: NavItem = {
    label: 'Audit log',
    href: adminAuditLogIndex.url(),
    icon: ScrollTextIcon,
};

/** The overview landing page, which opens the admin area. */
const adminOverviewNav: NavItem = {
    label: 'Overview',
    href: adminDashboard.url(),
    icon: GaugeIcon,
};

/** The admin entries, grouped under the Admin heading in sidebar and More. */
const adminNav: NavItem[] = [
    adminOverviewNav,
    adminAccountsNav,
    adminAiSettingsNav,
    adminPlansNav,
    adminFinanceNav,
    adminSubscribersNav,
    adminAuditLogNav,
];

/**
 * Whether the shared page props name an admin.
 *
 * It only decides which links are offered; the routes themselves refuse a
 * learner, so a hidden entry is a convenience rather than the check. A layout
 * mounted on its own in a test carries no page props, so the read is guarded.
 */
function useIsAdmin(): ComputedRef<boolean> {
    const page = usePage();

    return computed(() => {
        const props = page.props as
            | { auth?: { user?: { role?: string } } }
            | undefined;

        return props?.auth?.user?.role === 'admin';
    });
}

/**
 * The Settings destinations this account may open.
 *
 * The backup screen dumps every account, so the entry appears only for an admin.
 */
export function useSettingsNav(): ComputedRef<NavItem[]> {
    const isAdmin = useIsAdmin();

    return computed(() =>
        isAdmin.value ? [...settingsNav, ...adminSettingsNav] : settingsNav,
    );
}

/**
 * Puts the admin entries in their own heading group just before Settings,
 * where they belong on every nav. A learner's nav stays one unheaded list.
 */
function withAdminSections(items: NavItem[], isAdmin: boolean): NavSection[] {
    if (!isAdmin) {
        return [{ items }];
    }

    const settingsPosition = items.findIndex(
        (item) => item.label === 'Settings',
    );

    if (settingsPosition === -1) {
        return [{ items }, { heading: 'Admin', items: adminNav }];
    }

    const before = items.slice(0, settingsPosition);
    const after = items.slice(settingsPosition);
    const sections: NavSection[] = [];

    if (before.length > 0) {
        sections.push({ items: before });
    }

    sections.push({ heading: 'Admin', items: adminNav });

    if (after.length > 0) {
        sections.push({ items: after });
    }

    return sections;
}

/**
 * Whether the shared page props report Premium as on sale.
 *
 * The Plans entry disappears for learners while no plan is active, because
 * there is nothing they could buy. An admin keeps the entry: the page they
 * reach explains that Premium is closed and links to plan management. A
 * layout mounted on its own in a test carries no page props, so the read
 * falls back to showing the entry.
 */
function usePremiumOffered(): ComputedRef<boolean> {
    const page = usePage();

    return computed(() => {
        const props = page.props as
            | { premium?: { offered?: boolean } }
            | undefined;

        return props?.premium?.offered ?? true;
    });
}

/** Drops the Plans entry for a learner while nothing is on sale. */
function withoutLockedPlans(
    items: NavItem[],
    offered: boolean,
    isAdmin: boolean,
): NavItem[] {
    if (offered || isAdmin) {
        return items;
    }

    const plansHref = plansIndex.url();

    return items.filter((item) => item.href !== plansHref);
}

/** The sidebar destinations, grouped under headings, for this account. */
export function useSidebarNavSections(): ComputedRef<NavSection[]> {
    const isAdmin = useIsAdmin();
    const offered = usePremiumOffered();

    return computed(() => {
        const items = withoutLockedPlans(
            sidebarNav,
            offered.value,
            isAdmin.value,
        );

        return withAdminSections(items, isAdmin.value);
    });
}

/** The sidebar destinations this account may open. */
export function useSidebarNav(): ComputedRef<NavItem[]> {
    const sections = useSidebarNavSections();

    return computed(() => sections.value.flatMap((section) => section.items));
}

/** The More sheet destinations, grouped under headings, for this account. */
export function useMobileMoreNavSections(): ComputedRef<NavSection[]> {
    const isAdmin = useIsAdmin();
    const offered = usePremiumOffered();

    return computed(() => {
        const items = withoutLockedPlans(
            mobileMoreNav,
            offered.value,
            isAdmin.value,
        );

        return withAdminSections(items, isAdmin.value);
    });
}

/** The destinations tucked behind the mobile "More" sheet for this account. */
export function useMobileMoreNav(): ComputedRef<NavItem[]> {
    const sections = useMobileMoreNavSections();

    return computed(() => sections.value.flatMap((section) => section.items));
}

function pathMatches(href: string, path: string): boolean {
    if (href === '/') {
        return path === '/';
    }

    return path === href || path.startsWith(`${href}/`);
}

/**
 * Finds the most specific nav item matching the current URL, scoped to a
 * single nav's hrefs.
 *
 * Scoping keeps each nav independent: on `/sessions/create` the sidebar
 * highlights "New session" rather than "Library", and on `/settings/import`
 * the sidebar highlights "Settings" while the settings nav highlights
 * "Import".
 */
export function useActiveHref() {
    const page = usePage();
    const path = computed(() => page.url?.split('?')[0] ?? '/');

    function activeWithin(hrefs: readonly string[]): string {
        const matches = hrefs.filter((href) => pathMatches(href, path.value));

        return matches.sort((a, b) => b.length - a.length)[0] ?? '';
    }

    return { activeWithin };
}
