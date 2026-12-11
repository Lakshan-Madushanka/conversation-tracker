<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    CheckIcon,
    CrownIcon,
    SparklesIcon,
    TriangleAlertIcon,
} from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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

const agreementUrl = agreementShow.url();

/** The trial is started with an explicit acceptance of this version. */
const trialForm = useForm({ accepted: false });

/** Checkout shares one form because only one plan is chosen at a time. */
const checkoutForm = useForm({ plan: '', accepted: false });

/** A plan move for an active subscriber. */
const changeForm = useForm({ plan: '' });

const cancelForm = useForm({});
const resumeForm = useForm({});

const currentPlanIndex = computed(() =>
    props.plans.findIndex((plan) => plan.current),
);

const subscribed = computed(() => props.subscription.subscribed);
const onTrial = computed(() => props.subscription.on_trial);
const onGracePeriod = computed(() => props.subscription.on_grace_period);

const currentPlanLabel = computed(
    () =>
        props.plans.find((plan) => plan.current)?.label ??
        props.subscription.current_plan ??
        'Premium',
);

const scheduledPlanLabel = computed(
    () =>
        props.plans.find((plan) => plan.scheduled)?.label ??
        props.subscription.scheduled_plan,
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

function moveTo(plan: BillingPlan): void {
    changeForm.plan = plan.value;
    changeForm.post(changePlan.url(), { preserveScroll: true });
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
            description="Review and Progress stay open while you are subscribed or inside the free trial. Everything else keeps working, always."
        />

        <p
            v-if="flash.success"
            role="status"
            class="mb-4 rounded-lg bg-muted px-3 py-2 text-sm break-words"
        >
            {{ flash.success }}
        </p>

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

        <!-- Where the learner stands today -->
        <Card class="mb-4">
            <CardHeader>
                <CardTitle class="flex flex-wrap items-center gap-2 text-base">
                    <SparklesIcon class="size-4" aria-hidden="true" />
                    Your access
                    <Badge v-if="premium" variant="secondary">Premium</Badge>
                    <Badge v-else variant="outline">Free</Badge>
                </CardTitle>
                <CardDescription v-if="subscribed && !onTrial">
                    You are on {{ currentPlanLabel }}.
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
                class="flex flex-wrap gap-2"
            >
                <Button
                    v-if="onGracePeriod"
                    :disabled="resumeForm.processing"
                    @click="resume"
                >
                    Keep my subscription
                </Button>
                <Button
                    v-else
                    variant="outline"
                    :disabled="cancelForm.processing"
                    @click="cancel"
                >
                    Cancel at period end
                </Button>

                <p v-if="onGracePeriod" class="text-sm text-muted-foreground">
                    Access continues until {{ longDate(subscription.ends_at) }}
                    and then ends, with no refund.
                </p>
                <p v-else class="text-sm text-muted-foreground">
                    Cancelling keeps access until the period ends, with no
                    refund.
                </p>
            </CardContent>
        </Card>

        <!-- The card-free trial -->
        <Card v-if="trial.available" class="mb-4 border-primary/30">
            <CardHeader>
                <CardTitle class="text-base">
                    Try Premium free for {{ trial.days }} days
                </CardTitle>
                <CardDescription>
                    {{ trial.credits }} trial credits, no card, once per
                    account. Review and Progress open at once.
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

                    <Button type="submit" :disabled="trialForm.processing">
                        Start the free trial
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- The catalogue -->
        <section aria-labelledby="plan-catalogue-heading">
            <h2 id="plan-catalogue-heading" class="sr-only">Choose a plan</h2>

            <div class="grid gap-4 sm:grid-cols-3">
                <Card
                    v-for="plan in plans"
                    :key="plan.value"
                    :class="{
                        'border-primary ring-1 ring-primary/20': plan.current,
                    }"
                >
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2 text-base">
                            {{ plan.label }}
                            <Badge v-if="plan.current" variant="secondary">
                                Current
                            </Badge>
                            <Badge v-else-if="plan.scheduled" variant="outline">
                                Scheduled
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            <span
                                class="text-2xl font-semibold text-foreground"
                            >
                                {{ plan.price }}
                            </span>
                            <span class="text-sm"> / month</span>
                        </CardDescription>
                    </CardHeader>

                    <CardContent class="space-y-2 text-sm">
                        <p class="flex items-start gap-2">
                            <CheckIcon
                                class="mt-0.5 size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            {{ plan.credits.toLocaleString() }} credits each
                            month
                        </p>
                        <p class="flex items-start gap-2">
                            <CheckIcon
                                class="mt-0.5 size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            Worth {{ plan.credit_value }} per AI credit
                        </p>
                        <p class="flex items-start gap-2">
                            <CheckIcon
                                class="mt-0.5 size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            Review, Progress and AI Mode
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
                                :disabled="
                                    !plan.configured || changeForm.processing
                                "
                                @click="moveTo(plan)"
                            >
                                {{
                                    isUpgrade(plan)
                                        ? `Upgrade to ${plan.label}`
                                        : `Change to ${plan.label}`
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
                                    ? `Choose ${plan.label}`
                                    : 'Not available yet'
                            }}
                        </Button>
                    </CardFooter>
                </Card>
            </div>
        </section>

        <!-- Checkout acceptance, shared by every plan button -->
        <Card v-if="!subscribed" class="mt-4">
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

        <p class="mt-6 text-sm text-muted-foreground">
            Card details are entered on Stripe's own secure page and never reach
            this app.
            <Link
                :href="agreementUrl"
                class="font-medium text-primary underline underline-offset-4"
            >
                Read the Premium agreement </Link
            >.
        </p>
    </div>
</template>
