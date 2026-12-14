<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { SearchIcon, ScrollTextIcon } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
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
import { relativeTime } from '@/lib/format';
import { index as auditLogIndex } from '@/routes/admin/auditLog';
import type {
    AuditActionOption,
    AuditFilterOption,
    AuditLogFilters,
    AuditLogRow,
} from '@/types';
import type { LaravelPaginator } from '@/types/types';

defineOptions({ layout: AppLayout });

const props = defineProps<{
    logs: LaravelPaginator<AuditLogRow>;
    filters: AuditLogFilters;
    actors: AuditFilterOption[];
    actions: AuditActionOption[];
    subjects: AuditFilterOption[];
}>();

const search = ref(props.filters.q);
const actor = ref(props.filters.actor ?? '');
const action = ref(props.filters.action ?? '');
const subject = ref(props.filters.subject ?? '');
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');

const selected = ref<AuditLogRow | null>(null);
const dialogOpen = ref(false);

const narrowed = computed(
    () =>
        props.filters.q !== '' ||
        props.filters.actor !== null ||
        props.filters.action !== null ||
        props.filters.subject !== null ||
        props.filters.from !== null ||
        props.filters.to !== null,
);

const countLabel = computed(() => {
    if (props.logs.total === 0) {
        return narrowed.value
            ? 'No audit rows match these filters'
            : 'No audit rows yet';
    }

    const fromRow = props.logs.from ?? 0;
    const toRow = props.logs.to ?? 0;

    return `Showing ${fromRow}–${toRow} of ${props.logs.total} audit rows`;
});

function visit(
    next: {
        q?: string;
        actor?: string;
        action?: string;
        subject?: string;
        from?: string;
        to?: string;
        page?: number;
    } = {},
): void {
    const query: Record<string, string | number> = {};

    const chosenSearch = (next.q ?? search.value).trim();
    if (chosenSearch !== '') query.q = chosenSearch;

    const chosenActor = next.actor ?? actor.value;
    if (chosenActor !== '') query.actor = chosenActor;

    const chosenAction = next.action ?? action.value;
    if (chosenAction !== '') query.action = chosenAction;

    const chosenSubject = next.subject ?? subject.value;
    if (chosenSubject !== '') query.subject = chosenSubject;

    const chosenFrom = next.from ?? from.value;
    if (chosenFrom !== '') query.from = chosenFrom;

    const chosenTo = next.to ?? to.value;
    if (chosenTo !== '') query.to = chosenTo;

    const page = next.page ?? 1;
    if (page > 1) query.page = page;

    router.get(
        auditLogIndex.url({ query }),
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

function chooseActor(value: unknown): void {
    actor.value = String(value);
    visit({ page: 1 });
}

function chooseAction(value: unknown): void {
    action.value = String(value);
    visit({ page: 1 });
}

function chooseSubject(value: unknown): void {
    subject.value = String(value);
    visit({ page: 1 });
}

function clearFilters(): void {
    search.value = '';
    actor.value = '';
    action.value = '';
    subject.value = '';
    from.value = '';
    to.value = '';

    visit({
        q: '',
        actor: '',
        action: '',
        subject: '',
        from: '',
        to: '',
        page: 1,
    });
}

function openDetails(row: AuditLogRow): void {
    selected.value = row;
    dialogOpen.value = true;
}

function whenLabel(row: AuditLogRow): string {
    return row.created_at === null ? '—' : relativeTime(row.created_at);
}

function subjectLabel(row: AuditLogRow): string {
    if (row.subject === null) {
        return '—';
    }

    return `${row.subject.type} #${row.subject.id ?? '—'}`;
}

function hasDetails(row: AuditLogRow): boolean {
    return (
        Object.keys(row.changes.old).length > 0 ||
        Object.keys(row.changes.new).length > 0 ||
        Object.keys(row.properties).length > 0
    );
}

function entries(record: Record<string, unknown>): Array<[string, string]> {
    return Object.entries(record).map(([key, value]) => [
        key,
        typeof value === 'string' ? value : JSON.stringify(value),
    ]);
}

function actorVariant(
    type: AuditLogRow['actor_type'],
): 'secondary' | 'outline' | 'destructive' {
    if (type === 'admin') return 'secondary';
    if (type === 'stripe') return 'destructive';

    return 'outline';
}
</script>

<template>
    <div>
        <Head title="Audit log">
            <meta name="robots" content="noindex, nofollow" head-key="robots" />
        </Head>

        <PageHeader
            title="Audit log"
            description="The append-only trail, newest first. Filter by actor, action, subject or date."
        />

        <form
            class="mb-4 rounded-xl border bg-card p-4"
            role="search"
            @submit.prevent="applySearch"
        >
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2">
                    <Label for="audit-search">Search the trail</Label>
                    <div class="mt-1.5 flex gap-2">
                        <Input
                            id="audit-search"
                            v-model="search"
                            type="search"
                            autocomplete="off"
                            placeholder="Description or action"
                        />
                        <Button type="submit">
                            <SearchIcon aria-hidden="true" />
                            Search
                        </Button>
                    </div>
                </div>

                <div>
                    <Label for="audit-actor">Actor</Label>
                    <NativeSelect
                        id="audit-actor"
                        class="mt-1.5 w-full"
                        :model-value="actor"
                        @update:model-value="chooseActor"
                    >
                        <NativeSelectOption value=""
                            >All actors</NativeSelectOption
                        >
                        <NativeSelectOption
                            v-for="option in props.actors"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div>
                    <Label for="audit-action">Action</Label>
                    <NativeSelect
                        id="audit-action"
                        class="mt-1.5 w-full"
                        :model-value="action"
                        @update:model-value="chooseAction"
                    >
                        <NativeSelectOption value=""
                            >All actions</NativeSelectOption
                        >
                        <NativeSelectOption
                            v-for="option in props.actions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div>
                    <Label for="audit-subject">Subject</Label>
                    <NativeSelect
                        id="audit-subject"
                        class="mt-1.5 w-full"
                        :model-value="subject"
                        @update:model-value="chooseSubject"
                    >
                        <NativeSelectOption value=""
                            >All subjects</NativeSelectOption
                        >
                        <NativeSelectOption
                            v-for="option in props.subjects"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <Label for="audit-from">From</Label>
                        <Input
                            id="audit-from"
                            v-model="from"
                            type="date"
                            class="mt-1.5"
                        />
                    </div>
                    <div>
                        <Label for="audit-to">To</Label>
                        <Input
                            id="audit-to"
                            v-model="to"
                            type="date"
                            class="mt-1.5"
                        />
                    </div>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap gap-2">
                <Button type="submit" variant="outline">Apply filters</Button>
                <Button
                    v-if="narrowed"
                    type="button"
                    variant="ghost"
                    @click="clearFilters"
                >
                    Clear filters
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
            v-if="props.logs.data.length === 0"
            :title="narrowed ? 'No matching rows' : 'No audit rows yet'"
            :description="
                narrowed
                    ? 'Try a different actor, action, subject or date.'
                    : 'Events appear here as accounts act.'
            "
            :icon="ScrollTextIcon"
        />

        <template v-else>
            <ul class="grid gap-3 md:hidden" aria-label="Audit rows">
                <li
                    v-for="row in props.logs.data"
                    :key="row.id"
                    class="rounded-xl border bg-card p-4"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium">{{ row.label }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ row.action }} · {{ whenLabel(row) }}
                            </p>
                        </div>
                        <Badge :variant="actorVariant(row.actor_type)">
                            {{ row.actor_type_label }}
                        </Badge>
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                        <div>
                            <dt class="text-muted-foreground">Actor</dt>
                            <dd>{{ row.actor ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Subject</dt>
                            <dd>{{ subjectLabel(row) }}</dd>
                        </div>
                    </dl>

                    <Button
                        v-if="hasDetails(row)"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="mt-3 w-full"
                        @click="openDetails(row)"
                    >
                        Details
                    </Button>
                </li>
            </ul>

            <div class="hidden rounded-xl border bg-card md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>When</TableHead>
                            <TableHead>Actor</TableHead>
                            <TableHead>Action</TableHead>
                            <TableHead>Subject</TableHead>
                            <TableHead class="text-right">Details</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in props.logs.data" :key="row.id">
                            <TableCell class="whitespace-nowrap">
                                {{ whenLabel(row) }}
                            </TableCell>
                            <TableCell>
                                <span class="block">{{
                                    row.actor ?? '—'
                                }}</span>
                                <Badge
                                    :variant="actorVariant(row.actor_type)"
                                    class="mt-1"
                                >
                                    {{ row.actor_type_label }}
                                </Badge>
                            </TableCell>
                            <TableCell>
                                <span class="font-medium">{{ row.label }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.action }}</span
                                >
                            </TableCell>
                            <TableCell>{{ subjectLabel(row) }}</TableCell>
                            <TableCell class="text-right">
                                <Button
                                    v-if="hasDetails(row)"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="openDetails(row)"
                                >
                                    Details
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <nav
                v-if="props.logs.last_page > 1"
                class="mt-6 flex items-center justify-between gap-3"
                aria-label="Audit pages"
            >
                <Button
                    v-if="props.logs.prev_page_url"
                    as-child
                    variant="outline"
                >
                    <Link :href="props.logs.prev_page_url" preserve-scroll>
                        Previous
                    </Link>
                </Button>
                <Button v-else variant="outline" disabled>Previous</Button>

                <p class="text-sm text-muted-foreground">
                    Page {{ props.logs.current_page }} of
                    {{ props.logs.last_page }}
                </p>

                <Button
                    v-if="props.logs.next_page_url"
                    as-child
                    variant="outline"
                >
                    <Link :href="props.logs.next_page_url" preserve-scroll>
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
                    <DialogTitle>{{ selected.label }}</DialogTitle>
                </DialogHeader>

                <div class="space-y-4 text-sm">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                        <div>
                            <dt class="text-muted-foreground">Action</dt>
                            <dd>{{ selected.action }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Channel</dt>
                            <dd>{{ selected.channel }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Actor</dt>
                            <dd>
                                {{ selected.actor ?? '—' }}
                                ({{ selected.actor_type_label }})
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Subject</dt>
                            <dd>{{ subjectLabel(selected) }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">When</dt>
                            <dd>{{ selected.created_at }}</dd>
                        </div>
                    </dl>

                    <div v-if="Object.keys(selected.changes.new).length > 0">
                        <p class="font-medium">New values</p>
                        <dl class="mt-1 space-y-1">
                            <div
                                v-for="[key, value] in entries(
                                    selected.changes.new,
                                )"
                                :key="`new-${key}`"
                                class="grid grid-cols-[minmax(0,8rem)_1fr] gap-2"
                            >
                                <dt class="text-muted-foreground">{{ key }}</dt>
                                <dd class="break-words">{{ value }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div v-if="Object.keys(selected.changes.old).length > 0">
                        <p class="font-medium">Old values</p>
                        <dl class="mt-1 space-y-1">
                            <div
                                v-for="[key, value] in entries(
                                    selected.changes.old,
                                )"
                                :key="`old-${key}`"
                                class="grid grid-cols-[minmax(0,8rem)_1fr] gap-2"
                            >
                                <dt class="text-muted-foreground">{{ key }}</dt>
                                <dd class="break-words">{{ value }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div v-if="Object.keys(selected.properties).length > 0">
                        <p class="font-medium">Properties</p>
                        <dl class="mt-1 space-y-1">
                            <div
                                v-for="[key, value] in entries(
                                    selected.properties,
                                )"
                                :key="`prop-${key}`"
                                class="grid grid-cols-[minmax(0,8rem)_1fr] gap-2"
                            >
                                <dt class="text-muted-foreground">{{ key }}</dt>
                                <dd class="break-words">{{ value }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Close</Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
