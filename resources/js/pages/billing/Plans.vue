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

const planMeta: Record<
    string,
    { bestFor: string; feel: string; estimate: string }
> = {
    starter: {
        bestFor: 'Getting started',
        feel: 'Light weekly practice to build the habit.',
        estimate: 'Good for a few guided conversations each month.',
    },
    plus: {
        bestFor: 'Regular practice',
        feel: 'Steady practice with better value per credit.',
        estimate: 'Room for regular conversations and topic ideas.',
    },
    pro: {
        bestFor: 'Daily improvement',
        feel: 'Frequent practice with the best value per credit.',
        estimate: 'Built for daily practice and lots of feedback.',
    },
};

const includedFeatures = [
    'Everything in Free: sessions, notebooks, Collections, and your data export',
    'Smart review & exercises for the words and mistakes you collect',
    'Progress insights with streaks and activity tracking',
    'Guided conversation practice with interactive dialogues',
    'Instant feedback with clear corrections and better phrasing',
    'Conversation topic ideas when you are not sure what to practice',
    'Speak or type your answers, whichever feels comfortable',
    'Smart session notes that turn practice into saved feedback',
    'A face-to-face style speaking partner for natural practice',
] as const;

function metaFor(plan: BillingPlan): {
    bestFor: string;
    feel: string;
    estimate: string;
} {
    return (
        planMeta[plan.value] ?? {
            bestFor: 'Practice',
            feel: 'Practice credits for interactive features.',
            estimate: 'A monthly set of practice credits.',
        }
    );
}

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
            description="Practice more than notes. Review what you learn, track your progress, and get ready for guided conversation practice."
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

                    <Button type="submit" :disabled="trialForm.processing">
                        Start the free trial
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Shared benefits -->
        <section aria-labelledby="included-heading" class="mb-4">
            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <SparklesIcon class="size-4" aria-hidden="true" />
                        Included in every Premium plan
                    </CardTitle>
                    <CardDescription>
                        The same learning tools on Starter, Plus and Pro. The
                        plans differ in how many practice credits you get.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <ul class="grid gap-2 text-sm sm:grid-cols-2">
                        <li
                            v-for="feature in includedFeatures"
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
        <section aria-labelledby="plan-catalogue-heading">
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
                                {{ plan.label }}
                            </CardTitle>
                            <Badge v-if="plan.current" variant="secondary">
                                Current
                            </Badge>
                            <Badge v-else-if="plan.scheduled" variant="outline">
                                Scheduled
                            </Badge>
                            <Badge
                                v-else-if="plan.value === 'plus'"
                                variant="secondary"
                            >
                                Most popular
                            </Badge>
                            <Badge
                                v-else-if="plan.value === 'pro'"
                                variant="outline"
                            >
                                Best value
                            </Badge>
                        </div>
                        <CardDescription>
                            {{ metaFor(plan).bestFor }}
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
                            <li class="flex items-start gap-2">
                                <CheckIcon
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span>
                                    <strong class="font-medium text-foreground">
                                        {{ plan.credits.toLocaleString() }}
                                        practice credits
                                    </strong>
                                    each month
                                </span>
                            </li>
                            <li class="flex items-start gap-2">
                                <CheckIcon
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span>
                                    Worth {{ plan.credit_value }} per practice
                                    credit
                                </span>
                            </li>
                            <li class="flex items-start gap-2">
                                <CheckIcon
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span>{{ metaFor(plan).feel }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <CheckIcon
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span>
                                    Review, Progress and upcoming interactive
                                    practice
                                </span>
                            </li>
                        </ul>

                        <p
                            class="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground"
                        >
                            {{ metaFor(plan).estimate }} Estimates depend on
                            current model rates and how you practice.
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
