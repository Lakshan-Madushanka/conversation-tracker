import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { router } from '@inertiajs/vue3';
import Index from '@/pages/admin/Accounts.vue';
import type { AdminAccountFilters, AdminAccountRow } from '@/types';
import type { LaravelPaginator } from '@/types/types';

function account(overrides: Partial<AdminAccountRow> = {}): AdminAccountRow {
    return {
        id: 1,
        name: 'Ada Lovelace',
        email: 'ada@example.com',
        role: 'learner',
        role_label: 'Learner',
        verified: true,
        status: 'active',
        status_label: 'Active',
        created_at: '2026-09-01T09:00:00.000000Z',
        last_sign_in_at: '2026-10-12T08:30:00.000000Z',
        ...overrides,
    };
}

function filters(
    overrides: Partial<AdminAccountFilters> = {},
): AdminAccountFilters {
    return {
        q: '',
        role: null,
        status: 'all',
        ...overrides,
    };
}

function paginator(
    rows: AdminAccountRow[],
    overrides: Partial<LaravelPaginator<AdminAccountRow>> = {},
): LaravelPaginator<AdminAccountRow> {
    return {
        current_page: 1,
        data: rows,
        first_page_url: '/admin/accounts?page=1',
        from: rows.length === 0 ? null : 1,
        last_page: 1,
        last_page_url: '/admin/accounts?page=1',
        links: [],
        next_page_url: null,
        path: '/admin/accounts',
        per_page: 25,
        prev_page_url: null,
        to: rows.length === 0 ? null : rows.length,
        total: rows.length,
        ...overrides,
    };
}

function mountPage(
    overrides: Partial<{
        accounts: LaravelPaginator<AdminAccountRow>;
        filters: AdminAccountFilters;
    }> = {},
) {
    return mount(Index, {
        props: {
            accounts: paginator([account()]),
            filters: filters(),
            ...overrides,
        },
    });
}

type Wrapper = ReturnType<typeof mountPage>;

/** The address and options of the last listing request. */
function lastRequest(get: { mock: { calls: unknown[][] } }): {
    url: string;
    options: Record<string, unknown>;
} {
    const call = get.mock.calls.at(-1);

    if (call === undefined) {
        throw new Error('No listing request was made.');
    }

    return {
        url: String(call[0]),
        options: (call[2] ?? {}) as Record<string, unknown>,
    };
}

function search(wrapper: Wrapper): Promise<void> {
    return wrapper.find('form').trigger('submit');
}

afterEach(() => {
    vi.restoreAllMocks();
});

describe('the admin account list', () => {
    it('shows identity, role, verification, status and both dates for an account', () => {
        const wrapper = mountPage({
            accounts: paginator([
                account({
                    name: 'Grace Hopper',
                    email: 'grace@example.com',
                    role: 'admin',
                    role_label: 'Admin',
                    verified: false,
                    status: 'suspended',
                    status_label: 'Suspended',
                    created_at: '2026-09-01T09:00:00.000000Z',
                    last_sign_in_at: null,
                }),
            ]),
        });

        const text = wrapper.text();

        expect(text).toContain('Grace Hopper');
        expect(text).toContain('grace@example.com');
        expect(text).toContain('Admin');
        expect(text).toContain('Suspended');
        expect(text).toContain('No');
        expect(text).toContain('Never');
        expect(text).toContain('Sep');
    });

    it('says how many accounts are showing', () => {
        const wrapper = mountPage({
            accounts: paginator([account(), account({ id: 2 })], {
                total: 12,
                to: 2,
            }),
        });

        expect(wrapper.text()).toContain('Showing 1–2 of 12 accounts');
    });

    it('announces an empty list differently when a filter narrows it', () => {
        const narrowed = mountPage({
            accounts: paginator([], { total: 0 }),
            filters: filters({ q: 'nobody' }),
        });

        expect(narrowed.text()).toContain('No accounts match these filters');

        const bare = mountPage({
            accounts: paginator([], { total: 0 }),
        });

        expect(bare.text()).toContain('No accounts yet');
    });

    it('sends the search through the address, keeping the chosen role and status', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        const wrapper = mountPage({
            filters: filters({ role: 'admin', status: 'suspended' }),
        });

        await wrapper.find('#account-search').setValue('  Ada  ');
        await search(wrapper);

        const request = lastRequest(get);

        expect(request.url).toContain('/admin/accounts?');
        expect(request.url).toContain('q=Ada');
        expect(request.url).toContain('role=admin');
        expect(request.url).toContain('status=suspended');
        expect(request.options).toMatchObject({
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    });

    it('sends a role choice through the address, keeping the search and status', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        const wrapper = mountPage({
            filters: filters({ q: 'ada', status: 'active' }),
        });

        await wrapper.find('#account-role').setValue('admin');

        const request = lastRequest(get);

        expect(request.url).toContain('role=admin');
        expect(request.url).toContain('q=ada');
        expect(request.url).toContain('status=active');
    });

    it('sends a status choice through the address, keeping the search and role', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        const wrapper = mountPage({
            filters: filters({ q: 'ada', role: 'learner' }),
        });

        await wrapper.find('#account-status').setValue('pending_deletion');

        const request = lastRequest(get);

        expect(request.url).toContain('status=pending_deletion');
        expect(request.url).toContain('q=ada');
        expect(request.url).toContain('role=learner');
    });

    it('clears the search and both filters at once', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        const wrapper = mountPage({
            filters: filters({ q: 'ada', role: 'admin', status: 'suspended' }),
        });

        const clear = wrapper
            .findAll('button')
            .find((button) =>
                button.text().includes('Clear search and filters'),
            );

        await clear?.trigger('click');

        const request = lastRequest(get);

        expect(request.url).not.toContain('q=');
        expect(request.url).not.toContain('role=');
        expect(request.url).not.toContain('status=');
    });

    it('keeps the filters in the next page’s link', () => {
        const wrapper = mountPage({
            accounts: paginator([account()], {
                current_page: 1,
                last_page: 2,
                total: 30,
                next_page_url:
                    '/admin/accounts?q=ada&role=admin&status=active&page=2',
            }),
            filters: filters({ q: 'ada', role: 'admin', status: 'active' }),
        });

        expect(wrapper.text()).toContain('Page 1 of 2');

        const next = wrapper.find('a[href*="page=2"]');

        expect(next.attributes('href')).toContain('q=ada');
        expect(next.attributes('href')).toContain('role=admin');
        expect(next.attributes('href')).toContain('status=active');
    });
});
