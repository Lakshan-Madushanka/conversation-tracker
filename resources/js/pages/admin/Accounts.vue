<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { SearchIcon, UsersIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import {
    demote as demoteAccount,
    index as adminAccountsIndex,
    markEmailVerified as markEmailVerifiedAccount,
    promote as promoteAccount,
    reinstate as reinstateAccount,
    resetSignInMethods as resetSignInMethodsAccount,
    sendPasswordReset as sendPasswordResetAccount,
    suspend as suspendAccount,
} from '@/routes/admin/accounts';
import type { AdminAccountFilters, AdminAccountRow } from '@/types';
import type { LaravelPaginator } from '@/types/types';

defineOptions({ layout: AppLayout });

const props = defineProps<{
    accounts: LaravelPaginator<AdminAccountRow>;
    filters: AdminAccountFilters;
    status?: string | null;
}>();

/**
 * The account list: identity and status only.
 *
 * An admin's job here is to help someone sign in. No row carries a session, a
 * notebook, a review or a progress fact, and the server refuses the read to
 * anyone who is not an admin.
 */

const page = usePage();
const currentUserId = computed(() => page.props.auth.user?.id ?? null);

const search = ref<string>(props.filters.q);
const role = ref<string>(props.filters.role ?? '');
const status = ref<string>(props.filters.status);

const selected = ref<AdminAccountRow | null>(null);
const dialogOpen = ref(false);

const suspendForm = useForm({
    confirm: '',
});

const promoteForm = useForm<{
    current_password: string;
    role?: string;
}>({
    current_password: '',
});

const demoteForm = useForm<{
    current_password: string;
    confirm: string;
    role?: string;
}>({
    current_password: '',
    confirm: '',
});

const resetSignInForm = useForm<{
    current_password: string;
    confirm: string;
}>({
    current_password: '',
    confirm: '',
});

watch(dialogOpen, (open) => {
    if (!open) {
        selected.value = null;
        suspendForm.reset();
        suspendForm.clearErrors();
        promoteForm.reset();
        promoteForm.clearErrors();
        demoteForm.reset();
        demoteForm.clearErrors();
        resetSignInForm.reset();
        resetSignInForm.clearErrors();
    }
});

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

const isOwnAccount = computed(() => selected.value?.id === currentUserId.value);

const canSuspend = computed(
    () =>
        selected.value !== null &&
        !isOwnAccount.value &&
        selected.value.status === 'active',
);

const canReinstate = computed(
    () =>
        selected.value !== null &&
        !isOwnAccount.value &&
        (selected.value.status === 'suspended' ||
            selected.value.status === 'pending_deletion'),
);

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

    const pageNumber = next.page ?? 1;

    if (pageNumber > 1) {
        query.page = pageNumber;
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

function openActions(account: AdminAccountRow): void {
    selected.value = account;
    suspendForm.reset();
    suspendForm.clearErrors();
    dialogOpen.value = true;
}

function submitSuspend(): void {
    if (selected.value === null) {
        return;
    }

    suspendForm.post(suspendAccount.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
}

function submitReinstate(): void {
    if (selected.value === null) {
        return;
    }

    router.post(
        reinstateAccount.url(selected.value.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        },
    );
}

function submitPromote(): void {
    if (selected.value === null) {
        return;
    }

    promoteForm.post(promoteAccount.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
}

function submitDemote(): void {
    if (selected.value === null) {
        return;
    }

    demoteForm.post(demoteAccount.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
}

function submitSendPasswordReset(): void {
    if (selected.value === null) {
        return;
    }

    router.post(
        sendPasswordResetAccount.url(selected.value.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        },
    );
}

function submitMarkEmailVerified(): void {
    if (selected.value === null) {
        return;
    }

    router.post(
        markEmailVerifiedAccount.url(selected.value.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        },
    );
}

function submitResetSignInMethods(): void {
    if (selected.value === null) {
        return;
    }

    resetSignInForm.post(resetSignInMethodsAccount.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    });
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
    return account.created_at === null ? '�?"' : shortDate(account.created_at);
}

function signInLabel(account: AdminAccountRow): string {
    return account.last_sign_in_at === null
        ? 'Never'
        : shortDate(account.last_sign_in_at);
}
</script>

<template>
    <div>
        <Head title="Accounts">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Accounts"
            description="Who can sign in, and where each account stands. Identity and status only."
        />

        <p
            v-if="props.status"
            role="status"
            class="mb-4 rounded-lg bg-muted px-3 py-2 text-sm"
        >
            {{ props.status }}
        </p>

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

                    <div class="mt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="w-full"
                            @click="openActions(account)"
                        >
                            Manage account
                        </Button>
                    </div>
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
                            <TableHead class="text-right">Actions</TableHead>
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
                            <TableCell class="text-right">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="openActions(account)"
                                >
                                    Manage
                                </Button>
                            </TableCell>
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

        <Dialog v-model:open="dialogOpen">
            <DialogContent
                v-if="selected"
                class="max-h-[calc(100vh-2rem)] overflow-y-auto sm:max-w-2xl"
            >
                <DialogHeader>
                    <DialogTitle>Manage account</DialogTitle>
                    <DialogDescription>
                        {{ selected.name }} ({{ selected.email }})
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4 text-sm">
                    <p
                        v-if="props.status"
                        role="status"
                        class="rounded-lg bg-muted px-3 py-2 text-sm"
                    >
                        {{ props.status }}
                    </p>

                    <p class="text-muted-foreground">
                        Status:
                        <span class="font-medium text-foreground">{{
                            selected.status_label
                        }}</span>
                    </p>

                    <p v-if="isOwnAccount" class="text-muted-foreground">
                        You cannot change your own account from here.
                    </p>

                    <template v-else>
                        <!-- Suspend / Reinstate (existing) -->
                        <div v-if="canSuspend" class="space-y-3">
                            <p class="text-muted-foreground">
                                Suspending this account signs them out and
                                prevents sign-in until an admin reinstates it.
                                Their data is not deleted.
                            </p>

                            <form
                                class="space-y-3"
                                @submit.prevent="submitSuspend"
                            >
                                <div class="space-y-1.5">
                                    <Label for="suspend-confirm">
                                        Type {{ selected.email }} to confirm
                                    </Label>
                                    <Input
                                        id="suspend-confirm"
                                        v-model="suspendForm.confirm"
                                        type="text"
                                        autocomplete="off"
                                        :aria-invalid="
                                            Boolean(suspendForm.errors.confirm)
                                        "
                                        :aria-describedby="
                                            suspendForm.errors.confirm
                                                ? 'suspend-confirm-error'
                                                : undefined
                                        "
                                    />
                                    <p
                                        v-if="suspendForm.errors.confirm"
                                        id="suspend-confirm-error"
                                        role="alert"
                                        class="text-sm text-destructive"
                                    >
                                        {{ suspendForm.errors.confirm }}
                                    </p>
                                </div>

                                <DialogFooter class="gap-2">
                                    <DialogClose as-child>
                                        <Button type="button" variant="outline"
                                            >Cancel</Button
                                        >
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        :disabled="suspendForm.processing"
                                    >
                                        Suspend account
                                    </Button>
                                </DialogFooter>
                            </form>
                        </div>

                        <div v-else-if="canReinstate" class="space-y-3">
                            <p class="text-muted-foreground">
                                Reinstating this account restores sign-in. It
                                does not change their password, connected
                                accounts, or two-factor settings.
                            </p>

                            <DialogFooter class="gap-2">
                                <DialogClose as-child>
                                    <Button type="button" variant="outline"
                                        >Cancel</Button
                                    >
                                </DialogClose>
                                <Button type="button" @click="submitReinstate">
                                    Reinstate account
                                </Button>
                            </DialogFooter>
                        </div>

                        <!-- Role changes -->
                        <div
                            v-if="selected.status !== 'pending_deletion'"
                            class="space-y-3 border-t pt-4"
                        >
                            <p class="font-medium">Role</p>
                            <div
                                v-if="selected.role === 'learner'"
                                class="space-y-2"
                            >
                                <p class="text-muted-foreground">
                                    Promote this learner to admin.
                                </p>
                                <form
                                    class="space-y-2"
                                    @submit.prevent="submitPromote"
                                >
                                    <div class="space-y-1.5">
                                        <Label for="promote-password"
                                            >Your current password</Label
                                        >
                                        <Input
                                            id="promote-password"
                                            v-model="
                                                promoteForm.current_password
                                            "
                                            type="password"
                                            autocomplete="current-password"
                                            :aria-invalid="
                                                Boolean(
                                                    promoteForm.errors
                                                        .current_password,
                                                )
                                            "
                                        />
                                        <p
                                            v-if="
                                                promoteForm.errors
                                                    .current_password
                                            "
                                            role="alert"
                                            class="text-sm text-destructive"
                                        >
                                            {{
                                                promoteForm.errors
                                                    .current_password
                                            }}
                                        </p>
                                        <p
                                            v-if="promoteForm.errors.role"
                                            role="alert"
                                            class="text-sm text-destructive"
                                        >
                                            {{ promoteForm.errors.role }}
                                        </p>
                                    </div>
                                    <Button
                                        type="submit"
                                        :disabled="promoteForm.processing"
                                        >Promote to admin</Button
                                    >
                                </form>
                            </div>
                            <div v-else class="space-y-2">
                                <p class="text-muted-foreground">
                                    Demote this admin to learner. This requires
                                    typing their email and your password.
                                </p>
                                <form
                                    class="space-y-2"
                                    @submit.prevent="submitDemote"
                                >
                                    <div class="space-y-1.5">
                                        <Label for="demote-password"
                                            >Your current password</Label
                                        >
                                        <Input
                                            id="demote-password"
                                            v-model="
                                                demoteForm.current_password
                                            "
                                            type="password"
                                            autocomplete="current-password"
                                            :aria-invalid="
                                                Boolean(
                                                    demoteForm.errors
                                                        .current_password,
                                                )
                                            "
                                        />
                                        <p
                                            v-if="
                                                demoteForm.errors
                                                    .current_password
                                            "
                                            role="alert"
                                            class="text-sm text-destructive"
                                        >
                                            {{
                                                demoteForm.errors
                                                    .current_password
                                            }}
                                        </p>
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="demote-confirm"
                                            >Type {{ selected.email }} to
                                            confirm</Label
                                        >
                                        <Input
                                            id="demote-confirm"
                                            v-model="demoteForm.confirm"
                                            type="text"
                                            autocomplete="off"
                                            :aria-invalid="
                                                Boolean(
                                                    demoteForm.errors.confirm,
                                                )
                                            "
                                        />
                                        <p
                                            v-if="demoteForm.errors.confirm"
                                            role="alert"
                                            class="text-sm text-destructive"
                                        >
                                            {{ demoteForm.errors.confirm }}
                                        </p>
                                        <p
                                            v-if="demoteForm.errors.role"
                                            role="alert"
                                            class="text-sm text-destructive"
                                        >
                                            {{ demoteForm.errors.role }}
                                        </p>
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        :disabled="demoteForm.processing"
                                        >Demote to learner</Button
                                    >
                                </form>
                            </div>
                        </div>

                        <!-- Other actions -->
                        <div class="space-y-3 border-t pt-4">
                            <p class="font-medium">Help them sign in</p>
                            <div
                                v-if="selected.status !== 'pending_deletion'"
                                class="flex flex-wrap gap-2"
                            >
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="submitSendPasswordReset"
                                >
                                    Send password reset link
                                </Button>
                                <Button
                                    v-if="!selected.verified"
                                    type="button"
                                    variant="outline"
                                    @click="submitMarkEmailVerified"
                                >
                                    Mark email verified
                                </Button>
                            </div>
                            <div class="space-y-2">
                                <p class="text-muted-foreground">
                                    Reset sign-in methods: ends
                                    sessions/devices, rotates remember token,
                                    removes 2FA and recovery codes. Requires
                                    your password and typing their email.
                                </p>
                                <form
                                    class="space-y-2"
                                    @submit.prevent="submitResetSignInMethods"
                                >
                                    <div class="space-y-1.5">
                                        <Label for="reset-password"
                                            >Your current password</Label
                                        >
                                        <Input
                                            id="reset-password"
                                            v-model="
                                                resetSignInForm.current_password
                                            "
                                            type="password"
                                            autocomplete="current-password"
                                            :aria-invalid="
                                                Boolean(
                                                    resetSignInForm.errors
                                                        .current_password,
                                                )
                                            "
                                        />
                                        <p
                                            v-if="
                                                resetSignInForm.errors
                                                    .current_password
                                            "
                                            role="alert"
                                            class="text-sm text-destructive"
                                        >
                                            {{
                                                resetSignInForm.errors
                                                    .current_password
                                            }}
                                        </p>
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="reset-confirm"
                                            >Type {{ selected.email }} to
                                            confirm</Label
                                        >
                                        <Input
                                            id="reset-confirm"
                                            v-model="resetSignInForm.confirm"
                                            type="text"
                                            autocomplete="off"
                                            :aria-invalid="
                                                Boolean(
                                                    resetSignInForm.errors
                                                        .confirm,
                                                )
                                            "
                                        />
                                        <p
                                            v-if="
                                                resetSignInForm.errors.confirm
                                            "
                                            role="alert"
                                            class="text-sm text-destructive"
                                        >
                                            {{ resetSignInForm.errors.confirm }}
                                        </p>
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        :disabled="resetSignInForm.processing"
                                        >Reset sign-in methods</Button
                                    >
                                </form>
                            </div>
                        </div>
                    </template>

                    <DialogFooter
                        v-if="
                            isOwnAccount ||
                            (!canSuspend &&
                                !canReinstate &&
                                selected.status === 'pending_deletion')
                        "
                    >
                        <DialogClose as-child>
                            <Button type="button" variant="outline"
                                >Close</Button
                            >
                        </DialogClose>
                    </DialogFooter>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
