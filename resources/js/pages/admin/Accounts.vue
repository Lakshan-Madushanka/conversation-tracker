<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { SearchIcon, UsersIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { shortDate } from '@/lib/format';
import { index as adminAccountsIndex } from '@/routes/admin/accounts';
import type { AdminAccountFilters, AdminAccountRow } from '@/types';
import type { LaravelPaginator } from '@/types/types';

defineOptions({ layout: AppLayout });

const props = defineProps<{
    accounts: LaravelPaginator<AdminAccountRow>;
    filters: AdminAccountFilters;
}>();

/**
 * The account list: identity and status only.
 *
 * An admin's job here is to help someone sign in. No row carries a session, a
 * notebook, a review or a progress fact, and the server refuses the read to
 * anyone who is not an admin.
 */

const search = ref<string>(props.filters.q);
const role = ref<string>(props.filters.role ?? '');
const status = ref<string>(props.filters.status);

const roleChoices = [
    { value: '', label: 'All roles' },
    { value: 'learner', label: 'Learners' },
    { value: 'admin', label: 'Admins' },
];

const statusChoices = [
    { value: 'all', label: 'All statuses' },
    { value: 'active', label: 'Active' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'pending_deletion', label: 'Pending deletion' },
];

const narrowed = computed(
    () =>
        props.filters.q !== '' ||
        props.filters.role !== null ||
        props.filters.status !== 'all',
);

const countLabel = computed(() => {
    if (props.accounts.total === 0) {
        return narrowed.value
            ? 'No accounts match these filters'
            : 'No accounts yet';
    }

    const from = props.accounts.from ?? 0;
    const to = props.accounts.to ?? 0;

    return `Showing ${from}–${to} of ${props.accounts.total} accounts`;
});

/**
 * Read the list again with the chosen search and filters, keeping the page
 * itself so the search box never loses focus mid-visit.
 */
function visit(
    next: {
        q?: string;
        role?: string;
        status?: string;
        page?: number;
    } = {},
): void {
    const query: Record<string, string | number> = {};

    const chosenSearch = (next.q ?? search.value).trim();

    if (chosenSearch !== '') {
        query.q = chosenSearch;
    }

    const chosenRole = next.role ?? role.value;

    if (chosenRole !== '') {
        query.role = chosenRole;
    }

    const chosenStatus = next.status ?? status.value;

    if (chosenStatus !== 'all') {
        query.status = chosenStatus;
    }

    const page = next.page ?? 1;

    if (page > 1) {
        query.page = page;
    }

    router.get(
        adminAccountsIndex.url({ query }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function applySearch(): void {
    visit();
}

function chooseRole(value: unknown): void {
    role.value = String(value);

    visit({ page: 1 });
}

function chooseStatus(value: unknown): void {
    status.value = String(value);

    visit({ page: 1 });
}

function clearFilters(): void {
    search.value = '';
    role.value = '';
    status.value = 'all';

    visit({ q: '', role: '', status: 'all', page: 1 });
}

/** The colour a status wears, chosen for meaning rather than decoration. */
function statusVariant(
    accountStatus: AdminAccountRow['status'],
): 'secondary' | 'destructive' | 'outline' {
    if (accountStatus === 'suspended') {
        return 'destructive';
    }

    if (accountStatus === 'pending_deletion') {
        return 'outline';
    }

    return 'secondary';
}

function createdLabel(account: AdminAccountRow): string {
    return account.created_at === null ? '—' : shortDate(account.created_at);
}

function signInLabel(account: AdminAccountRow): string {
    return account.last_sign_in_at === null
        ? 'Never'
        : shortDate(account.last_sign_in_at);
}
</script>

<template>
    <div>
        <Head title="Accounts" />

        <PageHeader
            title="Accounts"
            description="Who can sign in, and where each account stands. Identity and status only."
        />

        <form
            class="mb-4 rounded-xl border bg-card p-4"
            role="search"
            @submit.prevent="applySearch"
        >
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="sm:col-span-2">
                    <Label for="account-search">Search accounts</Label>
                    <div class="mt-1.5 flex gap-2">
                        <Input
                            id="account-search"
                            v-model="search"
                            type="search"
                            autocomplete="off"
                            placeholder="Name or email"
                        />
                        <Button type="submit">
                            <SearchIcon aria-hidden="true" />
                            Search
                        </Button>
                    </div>
                </div>

                <div>
                    <Label for="account-role">Role</Label>
                    <NativeSelect
                        id="account-role"
                        class="mt-1.5 w-full"
                        :model-value="role"
                        @update:model-value="chooseRole"
                    >
                        <NativeSelectOption
                            v-for="choice in roleChoices"
                            :key="choice.value"
                            :value="choice.value"
                        >
                            {{ choice.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div>
                    <Label for="account-status">Status</Label>
                    <NativeSelect
                        id="account-status"
                        class="mt-1.5 w-full"
                        :model-value="status"
                        @update:model-value="chooseStatus"
                    >
                        <NativeSelectOption
                            v-for="choice in statusChoices"
                            :key="choice.value"
                            :value="choice.value"
                        >
                            {{ choice.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>
            </div>

            <div v-if="narrowed" class="mt-3">
                <Button type="button" variant="ghost" @click="clearFilters">
                    Clear search and filters
                </Button>
            </div>
        </form>

        <p
            class="mb-3 text-sm text-muted-foreground"
            role="status"
            aria-live="polite"
        >
            {{ countLabel }}
        </p>

        <EmptyState
            v-if="accounts.data.length === 0"
            :title="narrowed ? 'No matching accounts' : 'No accounts yet'"
            :description="
                narrowed
                    ? 'Try a different name, email, role or status.'
                    : 'Accounts appear here as people join.'
            "
            :icon="UsersIcon"
        />

        <template v-else>
            <!-- Narrow screens: one card per account, so nothing scrolls sideways. -->
            <ul class="grid gap-3 md:hidden" aria-label="Accounts">
                <li
                    v-for="account in accounts.data"
                    :key="account.id"
                    class="rounded-xl border bg-card p-4"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-medium">
                                {{ account.name }}
                            </p>
                            <p
                                class="truncate text-sm break-all text-muted-foreground"
                            >
                                {{ account.email }}
                            </p>
                        </div>
                        <Badge :variant="statusVariant(account.status)">
                            {{ account.status_label }}
                        </Badge>
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Role</dt>
                            <dd>{{ account.role_label }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Verified</dt>
                            <dd>{{ account.verified ? 'Yes' : 'No' }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Created</dt>
                            <dd>{{ createdLabel(account) }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Last sign-in</dt>
                            <dd>{{ signInLabel(account) }}</dd>
                        </div>
                    </dl>
                </li>
            </ul>

            <!-- Wider screens: the same row as a table. -->
            <div class="hidden rounded-xl border bg-card md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Name</TableHead>
                            <TableHead>Email</TableHead>
                            <TableHead>Role</TableHead>
                            <TableHead>Verified</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Created</TableHead>
                            <TableHead>Last sign-in</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="account in accounts.data"
                            :key="account.id"
                        >
                            <TableCell class="font-medium">
                                {{ account.name }}
                            </TableCell>
                            <TableCell>{{ account.email }}</TableCell>
                            <TableCell>{{ account.role_label }}</TableCell>
                            <TableCell>
                                {{ account.verified ? 'Yes' : 'No' }}
                            </TableCell>
                            <TableCell>
                                <Badge :variant="statusVariant(account.status)">
                                    {{ account.status_label }}
                                </Badge>
                            </TableCell>
                            <TableCell>{{ createdLabel(account) }}</TableCell>
                            <TableCell>{{ signInLabel(account) }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <nav
                v-if="accounts.last_page > 1"
                class="mt-6 flex items-center justify-between gap-3"
                aria-label="Account pages"
            >
                <Button
                    v-if="accounts.prev_page_url"
                    as-child
                    variant="outline"
                >
                    <Link :href="accounts.prev_page_url" preserve-scroll>
                        Previous
                    </Link>
                </Button>
                <Button v-else variant="outline" disabled>Previous</Button>

                <p class="text-sm text-muted-foreground">
                    Page {{ accounts.current_page }} of
                    {{ accounts.last_page }}
                </p>

                <Button
                    v-if="accounts.next_page_url"
                    as-child
                    variant="outline"
                >
                    <Link :href="accounts.next_page_url" preserve-scroll>
                        Next
                    </Link>
                </Button>
                <Button v-else variant="outline" disabled>Next</Button>
            </nav>
        </template>
    </div>
</template>
