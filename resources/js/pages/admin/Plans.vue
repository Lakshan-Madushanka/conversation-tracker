<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    GripVerticalIcon,
    LoaderCircleIcon,
    PencilIcon,
    PlusIcon,
    RefreshCwIcon,
    Trash2Icon,
    TriangleAlertIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { Reorder } from '@/components/ui/reorder';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout.vue';
import { useMergedFormErrors } from '@/lib/throttle';
import {
    deleteMethod as deletePlan,
    priceSync as priceSyncPlan,
    store as storePlan,
    update as updatePlan,
} from '@/routes/admin/plans';
import { update as setPlanActive } from '@/routes/admin/plans/active';
import { update as saveCommonBenefits } from '@/routes/admin/plans/commonBenefits';
import type { FlashMessages } from '@/types';
import type { AdminPlanRow, AdminPlansOverview } from '@/types/admin';

defineOptions({ layout: AppLayout });

const props = defineProps<AdminPlansOverview>();

const page = usePage();
const flash = computed(() => (page.props.flash ?? {}) as FlashMessages);
const pageErrors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
/** A delete refusal or Stripe failure that arrived outside the plan form. */
const pageError = computed(
    () => pageErrors.value.stripe ?? pageErrors.value.plan ?? '',
);

/** Announce the server's success note after an action changes the catalogue. */
function notifySuccess(): void {
    if (flash.value.success) {
        toast.success(flash.value.success);
    }
}

/**
 * One editable list line. The id survives body edits so the drag list can
 * still identify its row while the admin is typing.
 */
interface FeatureRow {
    id: string;
    body: string;
}

/** Which feature list a pending removal belongs to. */
type RemovalList = 'shared' | 'plan';

interface FeatureRemoval {
    list: RemovalList;
    row: FeatureRow;
}

let rowSequence = 0;

function newRow(body: string): FeatureRow {
    rowSequence += 1;

    return { id: `row-${rowSequence}`, body };
}

function move(rows: FeatureRow[], from: number, to: number): void {
    if (to < 0 || to >= rows.length) {
        return;
    }

    const [line] = rows.splice(from, 1);
    rows.splice(to, 0, line);
}

// --- Shared benefits ---------------------------------------------------

const benefitRows = ref<FeatureRow[]>(props.commonFeatures.map(newRow));
const newBenefit = ref('');
const benefitsForm = useForm({ features: [] as string[] });

function addBenefit(): void {
    const body = newBenefit.value.trim();

    if (body === '') {
        return;
    }

    benefitRows.value.push(newRow(body));
    newBenefit.value = '';
}

function saveBenefits(): void {
    benefitsForm.features = benefitRows.value
        .map((row) => row.body.trim())
        .filter((body) => body !== '');
    benefitsForm.submit('put', saveCommonBenefits.url(), {
        preserveScroll: true,
        onSuccess: () => {
            benefitRows.value = benefitsForm.features.map(newRow);
            notifySuccess();
        },
    });
}

// --- Plan create / edit ------------------------------------------------

interface PlanFormShape {
    name: string;
    label: string;
    price: string;
    credits: string;
    credit_value: string;
    description: string;
    features: string[];
}

const planDialogOpen = ref(false);
const planDialogSnapshot = ref<string | null>(null);
const editingPlan = ref<AdminPlanRow | null>(null);
const planFeatureRows = ref<FeatureRow[]>([]);
const newPlanFeature = ref('');

const planForm = useForm<PlanFormShape>({
    name: '',
    label: '',
    price: '',
    credits: '',
    credit_value: '',
    description: '',
    features: [],
});

function resetPlanForm(): void {
    planForm.name = '';
    planForm.label = '';
    planForm.price = '';
    planForm.credits = '';
    planForm.credit_value = '';
    planForm.description = '';
    planForm.features = [];
    planForm.defaults();
    planForm.clearErrors();
}

function currentPlanSnapshot(): string {
    return JSON.stringify({
        name: planForm.name,
        label: planForm.label,
        price: planForm.price,
        credits: planForm.credits,
        creditValue: planForm.credit_value,
        description: planForm.description,
        features: planFeatureRows.value
            .map((row) => row.body.trim())
            .filter((body) => body !== ''),
    });
}

function openCreatePlan(): void {
    editingPlan.value = null;
    resetPlanForm();
    planFeatureRows.value = [];
    newPlanFeature.value = '';
    planDialogSnapshot.value = currentPlanSnapshot();
    planDialogOpen.value = true;
}

function openEditPlan(plan: AdminPlanRow): void {
    editingPlan.value = plan;
    planForm.clearErrors();
    planForm.name = plan.name;
    planForm.label = plan.label ?? '';
    planForm.price = (plan.price_cents / 100).toFixed(2);
    planForm.credits = String(plan.credits);
    planForm.credit_value = plan.credit_value;
    planForm.description = plan.description ?? '';
    planForm.features = [];
    planForm.defaults();
    planFeatureRows.value = plan.features.map(newRow);
    newPlanFeature.value = '';
    planDialogSnapshot.value = currentPlanSnapshot();
    planDialogOpen.value = true;
}

function addPlanFeature(): void {
    const body = newPlanFeature.value.trim();

    if (body === '') {
        return;
    }

    planFeatureRows.value.push(newRow(body));
    newPlanFeature.value = '';
}

function submitPlan(): void {
    const target = editingPlan.value;

    planForm.features = planFeatureRows.value
        .map((row) => row.body.trim())
        .filter((body) => body !== '');
    planForm.submit(
        target ? 'put' : 'post',
        target ? updatePlan.url(target.id) : storePlan.url(),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (Object.keys(planForm.errors).length === 0) {
                    planDialogOpen.value = false;
                    planDialogSnapshot.value = null;
                    resetPlanForm();
                    planFeatureRows.value = [];
                    newPlanFeature.value = '';
                    notifySuccess();
                }
            },
        },
    );
}

// --- Active switch and delete ------------------------------------------

const deletingPlan = ref<AdminPlanRow | null>(null);
const switchingPlanId = ref<number | null>(null);
const syncingPlanId = ref<number | null>(null);
const featureRemovalOpen = ref(false);
const featureRemovalTarget = ref<FeatureRemoval | null>(null);

const featureRemovalTitle = computed(() =>
    featureRemovalTarget.value?.list === 'shared'
        ? 'Remove this shared benefit?'
        : 'Remove this plan feature?',
);

const featureRemovalDescription = computed(() => {
    const pending = featureRemovalTarget.value;

    if (pending === null) {
        return '';
    }

    const body = pending.row.body.trim();
    const label = body === '' ? 'This feature' : `“${body}”`;
    const saved =
        pending.list === 'shared'
            ? 'when you save the shared benefits.'
            : 'when you save the plan.';

    return `${label} will be removed ${saved}`;
});

const featureRemovalConfirmLabel = computed(() =>
    featureRemovalTarget.value?.list === 'shared'
        ? 'Remove benefit'
        : 'Remove feature',
);

const featureRemovalCancelLabel = computed(() =>
    featureRemovalTarget.value?.list === 'shared'
        ? 'Keep benefit'
        : 'Keep feature',
);

function requestFeatureRemoval(list: RemovalList, row: FeatureRow): void {
    featureRemovalTarget.value = { list, row };
    featureRemovalOpen.value = true;
}

function cancelFeatureRemoval(): void {
    featureRemovalTarget.value = null;
    featureRemovalOpen.value = false;
}

function confirmFeatureRemoval(): void {
    const pending = featureRemovalTarget.value;

    if (pending === null) {
        return;
    }

    const rows =
        pending.list === 'shared' ? benefitRows.value : planFeatureRows.value;
    const index = rows.findIndex((row) => row.id === pending.row.id);

    if (index !== -1) {
        rows.splice(index, 1);
    }

    cancelFeatureRemoval();
}

const pendingMovesLabel = (plan: AdminPlanRow): string =>
    `${plan.pending_price_moves} ${
        plan.pending_price_moves === 1 ? 'subscriber' : 'subscribers'
    }`;

function syncStatusCopy(plan: AdminPlanRow): string {
    if (plan.pending_price_moves === 0) {
        return plan.sync_state === 'failed'
            ? 'The last price sync failed. No renewing subscribers remain on an old price.'
            : 'Finishing the price sync and archiving the old price.';
    }

    if (plan.sync_state === 'failed') {
        return `${pendingMovesLabel(plan)} still renewing on the old price. Retry sync moves them without charging for the current period.`;
    }

    return `Moving ${pendingMovesLabel(plan)} to the new price. Old prices stay valid until they finish.`;
}

const planErrors = useMergedFormErrors(planForm);

function retryPriceSync(plan: AdminPlanRow): void {
    syncingPlanId.value = plan.id;
    router.post(
        priceSyncPlan.url(plan.id),
        {},
        {
            preserveScroll: true,
            onSuccess: notifySuccess,
            onFinish: () => {
                syncingPlanId.value = null;
            },
        },
    );
}

function flipActive(plan: AdminPlanRow, active: boolean): void {
    switchingPlanId.value = plan.id;
    router.put(
        setPlanActive.url(plan.id),
        { is_active: active },
        {
            preserveScroll: true,
            onSuccess: notifySuccess,
            onFinish: () => {
                switchingPlanId.value = null;
            },
        },
    );
}

function confirmDelete(): void {
    const plan = deletingPlan.value;

    if (plan === null) {
        return;
    }

    deletingPlan.value = null;
    router.delete(deletePlan.url(plan.id), {
        preserveScroll: true,
        onSuccess: notifySuccess,
    });
}

const hasUnsavedPlanChanges = computed(() => {
    if (!planDialogOpen.value || planDialogSnapshot.value === null) {
        return false;
    }

    return (
        newPlanFeature.value.trim() !== '' ||
        currentPlanSnapshot() !== planDialogSnapshot.value
    );
});

const hasUnsavedChanges = computed(() => {
    if (newBenefit.value.trim() !== '') {
        return true;
    }

    const benefits = benefitRows.value.map((row) => row.body.trim());
    if (benefits.join('\u0000') !== props.commonFeatures.join('\u0000')) {
        return true;
    }

    return hasUnsavedPlanChanges.value;
});

const discardPlanChangesOpen = ref(false);

/** Ask before discarding edits made in the plan dialog. */
function handlePlanDialogChange(open: boolean): void {
    if (!open && planDialogOpen.value && hasUnsavedPlanChanges.value) {
        discardPlanChangesOpen.value = true;
        return;
    }

    planDialogOpen.value = open;
}

function cancelDiscardPlanChanges(): void {
    discardPlanChangesOpen.value = false;
}

function confirmDiscardPlanChanges(): void {
    discardPlanChangesOpen.value = false;
    planDialogOpen.value = false;
    planDialogSnapshot.value = null;
    resetPlanForm();
    planFeatureRows.value = [];
    newPlanFeature.value = '';
}

function confirmDiscardChanges(): boolean {
    return window.confirm('You have unsaved changes. Leave this page?');
}

/** Warn before an in-app visit or a full page exit discards edits. */
const stopWatchingNavigation = router.on('before', (event) => {
    const visit = event.detail.visit;

    if (
        visit.method !== 'get' ||
        visit.prefetch ||
        visit.only.length > 0 ||
        !hasUnsavedChanges.value
    ) {
        return;
    }

    if (!confirmDiscardChanges()) {
        return false;
    }
});

let currentHistoryEntry: { state: unknown; url: string } | null = null;

function rememberHistoryEntry(): void {
    currentHistoryEntry = {
        state: window.history.state,
        url: window.location.href,
    };
}

/**
 * Inertia restores back/forward visits from cached history, so its `before`
 * event never fires. Warn in the capture phase and put the URL back when the
 * user declines.
 */
function guardPopstate(event: PopStateEvent): void {
    if (!hasUnsavedChanges.value || confirmDiscardChanges()) {
        rememberHistoryEntry();
        return;
    }

    event.stopImmediatePropagation();

    if (currentHistoryEntry !== null) {
        window.history.pushState(
            currentHistoryEntry.state,
            '',
            currentHistoryEntry.url,
        );
    }
}

function warnBeforeUnload(event: BeforeUnloadEvent): void {
    if (!hasUnsavedChanges.value) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
}

onMounted(() => {
    rememberHistoryEntry();
    window.addEventListener('beforeunload', warnBeforeUnload);
    window.addEventListener('popstate', guardPopstate, true);
});

const stopWatchingHistory = router.on('success', rememberHistoryEntry);

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', warnBeforeUnload);
    window.removeEventListener('popstate', guardPopstate, true);
    stopWatchingNavigation();
    stopWatchingHistory();
});
</script>

<template>
    <div class="min-w-0 space-y-4">
        <Head title="Subscription plans" />

        <PageHeader
            title="Subscription plans"
            description="What Premium costs, what each plan promises, and which ones are on sale. Changes here appear on the learner's Plans page."
        >
            <template #actions>
                <Badge v-if="offered" variant="secondary"
                    >Premium is live</Badge
                >
                <Badge v-else variant="destructive">Premium is hidden</Badge>
                <Button @click="openCreatePlan">
                    <PlusIcon aria-hidden="true" />
                    New plan
                </Button>
            </template>
        </PageHeader>

        <Alert v-if="!offered" class="border-primary/30">
            <TriangleAlertIcon aria-hidden="true" />
            <AlertTitle>No plan is on sale</AlertTitle>
            <AlertDescription>
                While every plan is off, Premium stays closed to learners, the
                trial is refused, and the Plans page is hidden from their
                navigation. Turn one on to open Premium again.
            </AlertDescription>
        </Alert>

        <Alert v-if="flash.error" variant="destructive">
            <TriangleAlertIcon aria-hidden="true" />
            <AlertTitle>That did not work</AlertTitle>
            <AlertDescription>{{ flash.error }}</AlertDescription>
        </Alert>

        <Alert
            v-if="pageError && !planDialogOpen"
            variant="destructive"
            role="alert"
        >
            <TriangleAlertIcon aria-hidden="true" />
            <AlertTitle>That did not work</AlertTitle>
            <AlertDescription>{{ pageError }}</AlertDescription>
        </Alert>

        <!-- The catalogue -->
        <section aria-labelledby="plans-heading" class="space-y-4">
            <h2 id="plans-heading" class="text-lg font-semibold tracking-tight">
                Plans
            </h2>

            <p class="text-sm text-muted-foreground">
                Stripe products and monthly prices are managed automatically.
                Creating a plan creates its product and price; changing the
                price creates a new Stripe price and moves renewing subscribers
                in the background without charging them for the current period.
            </p>

            <p
                v-if="plans.length === 0"
                class="rounded-lg border border-dashed px-3 py-6 text-center text-sm text-muted-foreground"
            >
                No plans yet. Create one to put Premium on sale.
            </p>

            <Card v-for="plan in plans" :key="plan.id">
                <CardHeader>
                    <div class="flex flex-wrap items-center gap-2">
                        <CardTitle class="text-base">{{ plan.name }}</CardTitle>
                        <Badge variant="outline">{{ plan.slug }}</Badge>
                        <Badge v-if="plan.is_active" variant="secondary">
                            On sale
                        </Badge>
                        <Badge v-else>Off</Badge>
                        <Badge v-if="!plan.configured" variant="destructive">
                            No Stripe price
                        </Badge>
                        <Badge
                            v-if="plan.sync_state === 'failed'"
                            variant="destructive"
                        >
                            Sync failed
                        </Badge>
                        <Badge
                            v-else-if="plan.sync_state === 'pending'"
                            variant="secondary"
                        >
                            Syncing
                        </Badge>
                    </div>
                    <CardDescription>
                        {{ plan.price }} / month ·
                        {{ plan.credits.toLocaleString() }} credits per month ·
                        worth {{ plan.credit_value }} per credit ·
                        {{ plan.subscribers }} active
                        {{
                            plan.subscribers === 1
                                ? 'subscriber'
                                : 'subscribers'
                        }}
                    </CardDescription>
                </CardHeader>

                <CardContent class="space-y-2">
                    <p v-if="plan.label" class="text-sm text-muted-foreground">
                        {{ plan.label }}
                    </p>
                    <ol class="grid gap-1 text-sm sm:grid-cols-2">
                        <li
                            v-for="(feature, index) in plan.features"
                            :key="`${plan.id}-${index}`"
                            class="text-muted-foreground"
                        >
                            {{ index + 1 }}. {{ feature }}
                        </li>
                    </ol>
                    <p
                        v-if="plan.description"
                        class="text-xs text-muted-foreground"
                    >
                        {{ plan.description }}
                    </p>
                    <div
                        v-if="
                            plan.sync_state === 'pending' ||
                            plan.sync_state === 'failed'
                        "
                        class="flex flex-wrap items-center gap-2 rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground"
                    >
                        <span>{{ syncStatusCopy(plan) }}</span>
                        <Button
                            v-if="plan.pending_price_moves > 0"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="ms-auto"
                            :disabled="syncingPlanId === plan.id"
                            @click="retryPriceSync(plan)"
                        >
                            <LoaderCircleIcon
                                v-if="syncingPlanId === plan.id"
                                class="animate-spin"
                                aria-hidden="true"
                            />
                            <RefreshCwIcon v-else aria-hidden="true" />
                            Retry sync
                        </Button>
                    </div>
                    <p
                        v-if="!plan.editable"
                        class="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground"
                    >
                        Edits are locked for a week because a subscriber renews
                        within the next 7 days.
                    </p>
                </CardContent>

                <CardFooter
                    class="flex flex-wrap items-center gap-3 border-t pt-4"
                >
                    <div class="flex items-center gap-2">
                        <Switch
                            :model-value="plan.is_active"
                            :disabled="switchingPlanId === plan.id"
                            :aria-label="`Make ${plan.name} available to new subscribers`"
                            @update:model-value="
                                (value: boolean) => flipActive(plan, value)
                            "
                        />
                        <span class="text-sm">
                            {{ plan.is_active ? 'On sale' : 'Off' }}
                        </span>
                    </div>

                    <div class="ms-auto flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="!plan.editable"
                            @click="openEditPlan(plan)"
                        >
                            <PencilIcon aria-hidden="true" />
                            Edit
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="plan.subscribers > 0"
                            :title="
                                plan.subscribers > 0
                                    ? 'A plan with active subscriptions cannot be deleted.'
                                    : undefined
                            "
                            @click="deletingPlan = plan"
                        >
                            <Trash2Icon aria-hidden="true" />
                            Delete
                        </Button>
                    </div>
                </CardFooter>
            </Card>
        </section>

        <!-- Shared benefits -->
        <section aria-labelledby="benefits-heading">
            <Card>
                <CardHeader>
                    <CardTitle id="benefits-heading" class="text-base">
                        Included in every plan
                    </CardTitle>
                    <CardDescription>
                        The list learners see above the plans, in the order set
                        here.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-2">
                    <div class="flex gap-2">
                        <Label for="new-benefit" class="sr-only">
                            New benefit
                        </Label>
                        <Input
                            id="new-benefit"
                            v-model="newBenefit"
                            placeholder="Add a benefit…"
                            maxlength="200"
                            @keydown.enter.prevent="addBenefit"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            @click="addBenefit"
                        >
                            <PlusIcon aria-hidden="true" />
                            Add
                        </Button>
                    </div>

                    <Reorder
                        v-model="benefitRows"
                        :item-key="(row: FeatureRow) => row.id"
                    >
                        <template #default="{ item }">
                            <div
                                class="flex items-center gap-2 rounded-lg border bg-background px-2 py-1.5"
                            >
                                <button
                                    type="button"
                                    data-reorder-handle
                                    class="cursor-grab touch-none text-muted-foreground active:cursor-grabbing"
                                    aria-label="Drag to reorder"
                                >
                                    <GripVerticalIcon aria-hidden="true" />
                                </button>
                                <Input
                                    v-model="item.body"
                                    maxlength="200"
                                    class="border-0 px-1 shadow-none focus-visible:border-input"
                                    aria-label="Benefit text"
                                />
                                <div class="flex items-center">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="'Move up'"
                                        @click="
                                            move(
                                                benefitRows,
                                                benefitRows.indexOf(item),
                                                benefitRows.indexOf(item) - 1,
                                            )
                                        "
                                    >
                                        <ArrowUpIcon aria-hidden="true" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="'Move down'"
                                        @click="
                                            move(
                                                benefitRows,
                                                benefitRows.indexOf(item),
                                                benefitRows.indexOf(item) + 1,
                                            )
                                        "
                                    >
                                        <ArrowDownIcon aria-hidden="true" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="'Remove benefit'"
                                        @click="
                                            requestFeatureRemoval(
                                                'shared',
                                                item,
                                            )
                                        "
                                    >
                                        <Trash2Icon aria-hidden="true" />
                                    </Button>
                                </div>
                            </div>
                        </template>
                    </Reorder>

                    <p
                        v-if="benefitsForm.errors.features"
                        class="text-sm text-destructive"
                    >
                        {{ benefitsForm.errors.features }}
                    </p>
                </CardContent>
                <CardFooter>
                    <Button
                        :disabled="benefitsForm.processing"
                        @click="saveBenefits"
                    >
                        Save benefits
                    </Button>
                </CardFooter>
            </Card>
        </section>

        <!-- Create / edit dialog -->
        <Dialog :open="planDialogOpen" @update:open="handlePlanDialogChange">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingPlan === null
                                ? 'New plan'
                                : `Edit ${editingPlan.name}`
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            editingPlan === null
                                ? 'A new plan starts deactivated and hidden until its switch is turned on.'
                                : 'Changes apply to the learner Plans page at once.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitPlan">
                    <Alert
                        v-if="planErrors.stripe"
                        variant="destructive"
                        role="alert"
                    >
                        <TriangleAlertIcon aria-hidden="true" />
                        <AlertTitle>That did not work</AlertTitle>
                        <AlertDescription>
                            {{ planErrors.stripe }}
                        </AlertDescription>
                    </Alert>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="plan-name">Name</Label>
                            <Input
                                id="plan-name"
                                v-model="planForm.name"
                                required
                                maxlength="60"
                                placeholder="Starter"
                                :aria-invalid="Boolean(planForm.errors.name)"
                            />
                            <p
                                v-if="planForm.errors.name"
                                class="text-sm text-destructive"
                            >
                                {{ planForm.errors.name }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label for="plan-label">Tagline</Label>
                            <Input
                                id="plan-label"
                                v-model="planForm.label"
                                maxlength="60"
                                placeholder="Getting started"
                                :aria-invalid="Boolean(planForm.errors.label)"
                            />
                            <p
                                v-if="planForm.errors.label"
                                class="text-sm text-destructive"
                            >
                                {{ planForm.errors.label }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label for="plan-price">Price (USD / month)</Label>
                            <Input
                                id="plan-price"
                                v-model="planForm.price"
                                required
                                type="number"
                                step="0.01"
                                min="0.01"
                                placeholder="5.00"
                                :aria-invalid="Boolean(planForm.errors.price)"
                            />
                            <p
                                v-if="planForm.errors.price"
                                class="text-sm text-destructive"
                            >
                                {{ planForm.errors.price }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label for="plan-credits">Credits per month</Label>
                            <Input
                                id="plan-credits"
                                v-model="planForm.credits"
                                required
                                type="number"
                                step="1"
                                min="1"
                                placeholder="500"
                                :aria-invalid="Boolean(planForm.errors.credits)"
                            />
                            <p
                                v-if="planForm.errors.credits"
                                class="text-sm text-destructive"
                            >
                                {{ planForm.errors.credits }}
                            </p>
                        </div>
                        <div class="space-y-2">
                            <Label for="plan-credit-value">
                                Value per credit (USD)
                            </Label>
                            <Input
                                id="plan-credit-value"
                                v-model="planForm.credit_value"
                                required
                                placeholder="0.01"
                                :aria-invalid="
                                    Boolean(planForm.errors.credit_value)
                                "
                            />
                            <p
                                v-if="planForm.errors.credit_value"
                                class="text-sm text-destructive"
                            >
                                {{ planForm.errors.credit_value }}
                            </p>
                        </div>
                    </div>

                    <p class="text-xs text-muted-foreground">
                        Changing the price creates a new monthly Stripe price
                        and moves renewing subscribers in the background;
                        renaming or changing the description updates the Stripe
                        product only.
                    </p>

                    <div class="space-y-2">
                        <Label for="plan-description">Description</Label>
                        <Input
                            id="plan-description"
                            v-model="planForm.description"
                            maxlength="300"
                            placeholder="Who this plan suits, in one or two sentences."
                            :aria-invalid="Boolean(planForm.errors.description)"
                        />
                        <p
                            v-if="planForm.errors.description"
                            class="text-sm text-destructive"
                        >
                            {{ planForm.errors.description }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label>Features, in order</Label>
                        <div class="flex gap-2">
                            <Label for="new-plan-feature" class="sr-only">
                                New feature
                            </Label>
                            <Input
                                id="new-plan-feature"
                                v-model="newPlanFeature"
                                maxlength="200"
                                placeholder="500 practice credits each month"
                                @keydown.enter.prevent="addPlanFeature"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                @click="addPlanFeature"
                            >
                                <PlusIcon aria-hidden="true" />
                                Add
                            </Button>
                        </div>

                        <Reorder
                            v-model="planFeatureRows"
                            :item-key="(row: FeatureRow) => row.id"
                        >
                            <template #default="{ item }">
                                <div
                                    class="flex items-center gap-2 rounded-lg border bg-background px-2 py-1.5"
                                >
                                    <button
                                        type="button"
                                        data-reorder-handle
                                        class="cursor-grab touch-none text-muted-foreground active:cursor-grabbing"
                                        aria-label="Drag to reorder"
                                    >
                                        <GripVerticalIcon aria-hidden="true" />
                                    </button>
                                    <Input
                                        v-model="item.body"
                                        maxlength="200"
                                        class="border-0 px-1 shadow-none focus-visible:border-input"
                                        aria-label="Feature text"
                                    />
                                    <div class="flex items-center">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Move up"
                                            @click="
                                                move(
                                                    planFeatureRows,
                                                    planFeatureRows.indexOf(
                                                        item,
                                                    ),
                                                    planFeatureRows.indexOf(
                                                        item,
                                                    ) - 1,
                                                )
                                            "
                                        >
                                            <ArrowUpIcon aria-hidden="true" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Move down"
                                            @click="
                                                move(
                                                    planFeatureRows,
                                                    planFeatureRows.indexOf(
                                                        item,
                                                    ),
                                                    planFeatureRows.indexOf(
                                                        item,
                                                    ) + 1,
                                                )
                                            "
                                        >
                                            <ArrowDownIcon aria-hidden="true" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Remove feature"
                                            @click="
                                                requestFeatureRemoval(
                                                    'plan',
                                                    item,
                                                )
                                            "
                                        >
                                            <Trash2Icon aria-hidden="true" />
                                        </Button>
                                    </div>
                                </div>
                            </template>
                        </Reorder>

                        <p
                            v-if="planForm.errors.features"
                            class="text-sm text-destructive"
                        >
                            {{ planForm.errors.features }}
                        </p>
                    </div>

                    <DialogFooter>
                        <DialogClose as-child>
                            <Button type="button" variant="outline">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button type="submit" :disabled="planForm.processing">
                            {{
                                editingPlan === null
                                    ? 'Create plan'
                                    : 'Save plan'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Discard plan edits confirmation -->
        <ConfirmDialog
            :open="discardPlanChangesOpen"
            title="Discard unsaved changes?"
            description="Your edits to this plan will be lost."
            confirm-label="Discard changes"
            cancel-label="Keep editing"
            variant="warning"
            @update:open="
                (open: boolean) => {
                    discardPlanChangesOpen = open;
                }
            "
            @cancel="cancelDiscardPlanChanges"
            @confirm="confirmDiscardPlanChanges"
        />

        <!-- Feature removal confirmation -->
        <ConfirmDialog
            :open="featureRemovalOpen"
            :title="featureRemovalTitle"
            :description="featureRemovalDescription"
            :confirm-label="featureRemovalConfirmLabel"
            :cancel-label="featureRemovalCancelLabel"
            variant="warning"
            @update:open="
                (open: boolean) => {
                    featureRemovalOpen = open;
                }
            "
            @cancel="cancelFeatureRemoval"
            @confirm="confirmFeatureRemoval"
        />

        <!-- Delete confirmation -->
        <AlertDialog
            :open="deletingPlan !== null"
            @update:open="() => (deletingPlan = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Delete {{ deletingPlan?.name }}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        The plan and its feature list are removed. A plan with
                        active subscriptions cannot be deleted, and existing
                        payments and history are never touched.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Keep it</AlertDialogCancel>
                    <AlertDialogAction @click="confirmDelete">
                        Delete plan
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
