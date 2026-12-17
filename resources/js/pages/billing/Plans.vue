<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    CheckIcon,
    CrownIcon,
    SparklesIcon,
    TriangleAlertIcon,
} from '@lucide/vue';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { index as adminPlansIndex } from '@/routes/admin/plans';
import { show as agreementShow } from '@/routes/agreement';
import {
    cancel as cancelSubscription,
    checkout as startCheckout,
    resume as resumeSubscription,
    trial as startTrial,
} from '@/routes/billing';
import { update as changePlan } from '@/routes/billing/plan';
import type { BillingOverview, BillingPlan, FlashMessages } from '@/types';

defineOptions({ layout: AppLayout });

const props = defineProps<BillingOverview>();

const page = usePage();
const flash = computed(() => (page.props.flash ?? {}) as FlashMessages);
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');
const checkoutStatus = computed(() => {
    const status = new URL(page.url, 'http://localhost').searchParams.get(
        'checkout',
    );

    return status === 'success' || status === 'cancelled' ? status : null;
});

const agreementUrl = agreementShow.url();

/** The trial is started with an explicit acceptance of this version. */
const trialForm = useForm({ accepted: false });

/** Checkout shares one form because only one plan is chosen at a time. */
const checkoutForm = useForm({ plan: '', accepted: false });

/** A plan move for an active subscriber. */
const changeForm = useForm({ plan: '' });

const cancelForm = useForm({});
const resumeForm = useForm({});
const pendingSubscriptionAction = ref<'cancel' | 'resume' | null>(null);
const pendingPlanChange = ref<BillingPlan | null>(null);

const currentPlanIndex = computed(() =>
    props.plans.findIndex((plan) => plan.current),
);
const currentPlan = computed(
    () => props.plans.find((plan) => plan.current) ?? null,
);

const subscribed = computed(() => props.subscription.subscribed);
const onTrial = computed(() => props.subscription.on_trial);
const onGracePeriod = computed(() => props.subscription.on_grace_period);

const currentPlanLabel = computed(
    () =>
        currentPlan.value?.name ?? props.subscription.current_plan ?? 'Premium',
);

const scheduledPlanLabel = computed(
    () =>
        props.plans.find((plan) => plan.scheduled)?.name ??
        props.subscription.scheduled_plan,
);

/** "Starter, Plus and Pro", built from the plans the catalogue offers. */
const planNames = computed(() =>
    new Intl.ListFormat(undefined, {
        style: 'long',
        type: 'conjunction',
    }).format(props.plans.map((plan) => plan.name)),
);

function isUpgrade(plan: BillingPlan): boolean {
    return (
        currentPlanIndex.value !== -1 &&
        props.plans.indexOf(plan) > currentPlanIndex.value
    );
}

function startFreeTrial(): void {
    trialForm.post(startTrial.url(), { preserveScroll: true });
}

function subscribe(plan: BillingPlan): void {
    checkoutForm.plan = plan.value;
    checkoutForm.post(startCheckout.url(), { preserveScroll: true });
}

function requestPlanChange(plan: BillingPlan): void {
    pendingPlanChange.value = plan;
}

function confirmPlanChange(): void {
    const plan = pendingPlanChange.value;

    if (plan === null) {
        return;
    }

    pendingPlanChange.value = null;
    changeForm.plan = plan.value;
    changeForm.post(changePlan.url(), { preserveScroll: true });
}

function confirmSubscriptionAction(): void {
    const action = pendingSubscriptionAction.value;

    if (action === null) {
        return;
    }

    pendingSubscriptionAction.value = null;

    if (action === 'cancel') {
        cancel();
        return;
    }

    resume();
}

function closeSubscriptionConfirmation(open: boolean): void {
    if (!open) {
        pendingSubscriptionAction.value = null;
    }
}

function closePlanChangeConfirmation(open: boolean): void {
    if (!open) {
        pendingPlanChange.value = null;
    }
}

function cancel(): void {
    cancelForm.post(cancelSubscription.url(), { preserveScroll: true });
}

function resume(): void {
    resumeForm.post(resumeSubscription.url(), { preserveScroll: true });
}

function longDate(value: string | null): string {
    if (value === null) {
        return '';
    }

    return new Intl.DateTimeFormat(undefined, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(value));
}

/**
 * The server answers billing failures under several keys, including ones that
 * are not form fields (`trial`, `subscription`). Collect them into one alert.
 */
const anyError = computed(() => {
    const errors = Object.assign(
        {},
        trialForm.errors,
        checkoutForm.errors,
        changeForm.errors,
        cancelForm.errors,
        resumeForm.errors,
    ) as Record<string, string | undefined>;

    return (
        errors.accepted ??
        errors.trial ??
        errors.plan ??
        errors.subscription ??
        ''
    );
});
</script>

<template>
    <div class="min-w-0">
        <Head title="Plans" />

        <PageHeader
            title="Plans & Premium"
            description="Practice more than notes. Review what you learn, track your progress, and get ready for guided conversation practice."
        />

        <Alert
            v-if="checkoutStatus === 'success'"
            variant="success"
            role="status"
            class="mb-4"
        >
            <CheckIcon aria-hidden="true" />
            <AlertTitle>Checkout completed</AlertTitle>
            <AlertDescription>
                Stripe is confirming your subscription now. It may take a moment
                to appear below.
            </AlertDescription>
        </Alert>

        <Alert
            v-else-if="checkoutStatus === 'cancelled'"
            variant="destructive"
            class="mb-4"
        >
            <TriangleAlertIcon aria-hidden="true" />
            <AlertTitle>Checkout cancelled</AlertTitle>
            <AlertDescription>
                No subscription was created. You can choose a plan and try again
                when you are ready. Stripe does not provide a reason for this
                cancellation.
            </AlertDescription>
        </Alert>

        <Alert
            v-if="flash.success"
            variant="success"
            role="status"
            class="mb-4"
        >
            <CheckIcon aria-hidden="true" />
            <AlertTitle>Success</AlertTitle>
            <AlertDescription>{{ flash.success }}</AlertDescription>
        </Alert>

        <Alert v-if="flash.locked" class="mb-4">
            <TriangleAlertIcon aria-hidden="true" />
            <AlertTitle>That screen is part of Premium</AlertTitle>
            <AlertDescription>
                Review and Progress are open while your trial or subscription is
                active. Your sessions, notebooks, Collections and export are
                unchanged.
            </AlertDescription>
        </Alert>

        <Alert v-if="anyError" variant="destructive" class="mb-4">
            <TriangleAlertIcon aria-hidden="true" />
            <AlertTitle>That did not work</AlertTitle>
            <AlertDescription>{{ anyError }}</AlertDescription>
        </Alert>

        <!-- While no plan is on sale, only an admin can be here -->
        <Card v-if="!offered" class="mb-4 border-primary/30">
            <CardHeader>
                <CardTitle class="text-base">
                    Premium is not on sale right now
                </CardTitle>
                <CardDescription>
                    No plan is active, so Premium stays closed to learners and
                    trials are paused. Turn a plan on to open it again.
                </CardDescription>
            </CardHeader>
            <CardContent v-if="isAdmin">
                <Button as-child>
                    <Link :href="adminPlansIndex.url()">
                        <SparklesIcon aria-hidden="true" />
                        Manage plans
                    </Link>
                </Button>
            </CardContent>
        </Card>

        <!-- Where the learner stands today -->
        <Card
            class="mb-4 border-primary/30 bg-gradient-to-br from-primary/5 via-card to-card"
        >
            <CardHeader>
                <CardTitle class="flex flex-wrap items-center gap-2 text-base">
                    <SparklesIcon class="size-4" aria-hidden="true" />
                    Your access
                    <Badge v-if="premium" variant="secondary">Premium</Badge>
                    <Badge v-else variant="outline">Free</Badge>
                </CardTitle>
                <CardDescription v-if="subscribed && !onTrial">
                    Your Premium subscription is active.
                    <template v-if="scheduledPlanLabel">
                        At renewal your plan changes to
                        {{ scheduledPlanLabel }}.
                    </template>
                </CardDescription>
                <CardDescription v-else-if="onTrial">
                    Your free trial ends on
                    {{ longDate(trial.ends_at) }}. Subscribe before then to keep
                    Premium without a break.
                </CardDescription>
                <CardDescription v-else-if="trial.used">
                    Your free trial has ended. Choose a plan to open Review and
                    Progress again.
                </CardDescription>
                <CardDescription v-else>
                    Start the once-only free trial, or choose a plan.
                </CardDescription>
            </CardHeader>

            <CardContent
                v-if="subscribed && !onTrial"
                class="flex flex-col items-start gap-3"
            >
                <div
                    role="group"
                    aria-label="Current plan details"
                    class="flex w-full flex-col justify-between gap-3 rounded-xl border border-emerald-500/30 bg-emerald-50/70 p-4 sm:flex-row sm:items-center dark:bg-emerald-950/30"
                >
                    <div class="space-y-1">
                        <p
                            class="text-xs font-semibold tracking-wide text-emerald-800 uppercase dark:text-emerald-300"
                        >
                            Current plan
                        </p>
                        <p class="text-xl font-semibold text-foreground">
                            {{ currentPlanLabel }}
                        </p>
                        <p
                            v-if="scheduledPlanLabel"
                            class="text-sm text-muted-foreground"
                        >
                            Changes to {{ scheduledPlanLabel }} at renewal
                        </p>
                    </div>
                    <div v-if="currentPlan" class="sm:text-right">
                        <p class="text-lg font-semibold text-foreground">
                            {{ currentPlan.price }}
                            <span
                                class="text-sm font-normal text-muted-foreground"
                            >
                                / month
                            </span>
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ currentPlan.credits.toLocaleString() }} credits
                            per month
                        </p>
                    </div>
                </div>

                <div class="flex flex-col items-start gap-2">
                    <Button
                        v-if="onGracePeriod"
                        class="bg-emerald-600 text-white hover:bg-emerald-700 dark:bg-emerald-500 dark:hover:bg-emerald-600"
                        :disabled="resumeForm.processing"
                        @click="pendingSubscriptionAction = 'resume'"
                    >
                        Keep my subscription
                    </Button>
                    <Button
                        v-else
                        variant="destructive"
                        :disabled="cancelForm.processing"
                        @click="pendingSubscriptionAction = 'cancel'"
                    >
                        Cancel at period end
                    </Button>

                    <p
                        v-if="onGracePeriod"
                        class="text-sm text-muted-foreground"
                    >
                        Access continues until
                        {{ longDate(subscription.ends_at) }} and then ends, with
                        no refund.
                    </p>
                    <p v-else class="text-sm text-muted-foreground">
                        Cancelling keeps access until the period ends, with no
                        refund.
                    </p>
                </div>
            </CardContent>
        </Card>

        <!-- The card-free trial -->
        <Card v-if="trial.available" class="mb-4 border-primary/30">
            <CardHeader>
                <CardTitle class="text-base">
                    Try Premium free for {{ trial.days }} days
                </CardTitle>
                <CardDescription>
                    {{ trial.credits }} practice credits, no card, once per
                    account. Smart review and Progress open at once.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-3" @submit.prevent="startFreeTrial">
                    <div class="flex items-start gap-3">
                        <Checkbox
                            id="trial-agreement"
                            v-model="trialForm.accepted"
                            class="mt-0.5"
                            :aria-invalid="Boolean(trialForm.errors.accepted)"
                        />
                        <Label
                            for="trial-agreement"
                            class="text-sm leading-snug font-normal"
                        >
                            I have read and accept the
                            <Link
                                :href="agreementUrl"
                                class="font-medium text-primary underline underline-offset-4"
                            >
                                Premium agreement </Link
                            >.
                        </Label>
                    </div>
                    <p
                        v-if="trialForm.errors.accepted"
                        class="text-sm text-destructive"
                    >
                        {{ trialForm.errors.accepted }}
                    </p>

                    <Button
                        type="submit"
                        class="bg-emerald-600 text-white hover:bg-emerald-700 dark:bg-emerald-500 dark:hover:bg-emerald-600"
                        :disabled="trialForm.processing"
                    >
                        Start the free trial
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Shared benefits -->
        <section
            v-if="common_features.length"
            aria-labelledby="included-heading"
            class="mb-4"
        >
            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <SparklesIcon class="size-4" aria-hidden="true" />
                        Included in every Premium plan
                    </CardTitle>
                    <CardDescription>
                        The same learning tools on {{ planNames }}. The plans
                        differ in how many practice credits you get.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <ul class="grid gap-2 text-sm sm:grid-cols-2">
                        <li
                            v-for="feature in common_features"
                            :key="feature"
                            class="flex items-start gap-2"
                        >
                            <CheckIcon
                                class="mt-0.5 size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span>{{ feature }}</span>
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </section>

        <!-- The catalogue -->
        <section v-if="plans.length" aria-labelledby="plan-catalogue-heading">
            <h2
                id="plan-catalogue-heading"
                class="mb-3 text-lg font-semibold tracking-tight"
            >
                Choose a plan
            </h2>

            <div class="grid gap-4 sm:grid-cols-3">
                <Card
                    v-for="plan in plans"
                    :key="plan.value"
                    :class="{
                        'border-primary ring-1 ring-primary/20': plan.current,
                    }"
                >
                    <CardHeader>
                        <div class="flex flex-wrap items-center gap-2">
                            <CardTitle class="text-base">
                                {{ plan.name }}
                            </CardTitle>
                            <Badge v-if="plan.current" variant="secondary">
                                Current
                            </Badge>
                            <Badge v-else-if="plan.scheduled" variant="outline">
                                Scheduled
                            </Badge>
                        </div>
                        <CardDescription v-if="plan.label">
                            {{ plan.label }}
                        </CardDescription>
                        <p class="mt-2">
                            <span
                                class="text-2xl font-semibold text-foreground"
                            >
                                {{ plan.price }}
                            </span>
                            <span class="text-sm text-muted-foreground">
                                / month
                            </span>
                        </p>
                    </CardHeader>

                    <CardContent class="space-y-3 text-sm">
                        <ul class="space-y-2">
                            <li
                                v-for="feature in plan.features"
                                :key="feature"
                                class="flex items-start gap-2"
                            >
                                <CheckIcon
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span>{{ feature }}</span>
                            </li>
                        </ul>

                        <p
                            v-if="plan.description"
                            class="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground"
                        >
                            {{ plan.description }}
                        </p>
                    </CardContent>

                    <CardFooter class="flex flex-col items-stretch gap-2">
                        <template v-if="subscribed">
                            <Button
                                v-if="plan.current"
                                variant="outline"
                                disabled
                            >
                                <CrownIcon aria-hidden="true" />
                                Current plan
                            </Button>
                            <Button
                                v-else-if="plan.scheduled"
                                variant="outline"
                                disabled
                            >
                                Starts at renewal
                            </Button>
                            <Button
                                v-else
                                :variant="
                                    isUpgrade(plan) ? 'default' : 'outline'
                                "
                                :class="
                                    !isUpgrade(plan)
                                        ? 'border-amber-500/40 text-amber-700 hover:bg-amber-50 hover:text-amber-800 dark:text-amber-300 dark:hover:bg-amber-950/40'
                                        : undefined
                                "
                                :disabled="
                                    !plan.configured || changeForm.processing
                                "
                                @click="requestPlanChange(plan)"
                            >
                                {{
                                    isUpgrade(plan)
                                        ? `Upgrade to ${plan.name}`
                                        : `Change to ${plan.name}`
                                }}
                            </Button>
                        </template>

                        <Button
                            v-else
                            :variant="plan.configured ? 'default' : 'outline'"
                            :disabled="
                                !plan.configured || checkoutForm.processing
                            "
                            @click="subscribe(plan)"
                        >
                            {{
                                plan.configured
                                    ? `Choose ${plan.name}`
                                    : 'Not available yet'
                            }}
                        </Button>
                    </CardFooter>
                </Card>
            </div>
        </section>

        <!-- Trust details -->
        <ul
            class="mt-6 grid gap-2 text-sm text-muted-foreground sm:grid-cols-2"
        >
            <li>No card needed for the free trial.</li>
            <li>
                Credits renew monthly; unused plan credits do not roll over.
            </li>
            <li>
                When credits run out, only interactive practice pauses — your
                notes, sessions and export keep working.
            </li>
            <li>Upgrade now, downgrade at renewal, cancel anytime.</li>
        </ul>

        <!-- Checkout acceptance, shared by every plan button -->
        <Card v-if="!subscribed && plans.length" class="mt-4">
            <CardContent class="pt-6">
                <div class="flex items-start gap-3">
                    <Checkbox
                        id="checkout-agreement"
                        v-model="checkoutForm.accepted"
                        class="mt-0.5"
                        :aria-invalid="Boolean(checkoutForm.errors.accepted)"
                    />
                    <Label
                        for="checkout-agreement"
                        class="text-sm leading-snug font-normal"
                    >
                        I accept the
                        <Link
                            :href="agreementUrl"
                            class="font-medium text-primary underline underline-offset-4"
                        >
                            Premium agreement </Link
                        >. A plan renews monthly until cancelled, and cancelling
                        keeps access until the paid period ends.
                    </Label>
                </div>
                <p
                    v-if="checkoutForm.errors.accepted"
                    class="mt-2 text-sm text-destructive"
                >
                    {{ checkoutForm.errors.accepted }}
                </p>
            </CardContent>
        </Card>

        <p v-if="plans.length" class="mt-6 text-sm text-muted-foreground">
            Card details are entered on Stripe's own secure page and never reach
            this app.
            <Link
                :href="agreementUrl"
                class="font-medium text-primary underline underline-offset-4"
            >
                Read the Premium agreement </Link
            >.
        </p>

        <AlertDialog
            :open="pendingSubscriptionAction !== null"
            @update:open="closeSubscriptionConfirmation"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {{
                            pendingSubscriptionAction === 'cancel'
                                ? 'Cancel your subscription?'
                                : 'Resume your subscription?'
                        }}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        <template v-if="pendingSubscriptionAction === 'cancel'">
                            Premium access continues through the paid period,
                            but there is no refund. Any scheduled plan change
                            will also be removed.
                        </template>
                        <template v-else>
                            Your subscription will renew when the current paid
                            period ends. This removes the cancellation.
                        </template>
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>
                        {{
                            pendingSubscriptionAction === 'cancel'
                                ? 'Keep my subscription'
                                : 'Leave it cancelled'
                        }}
                    </AlertDialogCancel>
                    <AlertDialogAction
                        :variant="
                            pendingSubscriptionAction === 'cancel'
                                ? 'destructive'
                                : 'default'
                        "
                        :class="
                            pendingSubscriptionAction === 'resume'
                                ? 'bg-emerald-600 text-white hover:bg-emerald-700 dark:bg-emerald-500 dark:hover:bg-emerald-600'
                                : undefined
                        "
                        @click="confirmSubscriptionAction"
                    >
                        {{
                            pendingSubscriptionAction === 'cancel'
                                ? 'Cancel subscription'
                                : 'Resume subscription'
                        }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog
            :open="pendingPlanChange !== null"
            @update:open="closePlanChangeConfirmation"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {{
                            pendingPlanChange && isUpgrade(pendingPlanChange)
                                ? `Upgrade to ${pendingPlanChange.name}?`
                                : `Change to ${pendingPlanChange?.name ?? 'this plan'}?`
                        }}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        <template
                            v-if="
                                pendingPlanChange &&
                                isUpgrade(pendingPlanChange)
                            "
                        >
                            Your plan changes immediately. Stripe will apply a
                            prorated charge for the remaining billing period.
                        </template>
                        <template v-else-if="pendingPlanChange">
                            Your current plan stays active until renewal, then
                            changes to {{ pendingPlanChange.name }} at
                            {{ pendingPlanChange.price }} per month.
                        </template>
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Keep current plan</AlertDialogCancel>
                    <AlertDialogAction
                        :variant="
                            pendingPlanChange && isUpgrade(pendingPlanChange)
                                ? 'default'
                                : 'outline'
                        "
                        :class="
                            pendingPlanChange && !isUpgrade(pendingPlanChange)
                                ? 'border-amber-500/40 text-amber-700 hover:bg-amber-50 hover:text-amber-800 dark:text-amber-300 dark:hover:bg-amber-950/40'
                                : undefined
                        "
                        @click="confirmPlanChange"
                    >
                        {{
                            pendingPlanChange && isUpgrade(pendingPlanChange)
                                ? 'Upgrade now'
                                : 'Schedule change'
                        }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
