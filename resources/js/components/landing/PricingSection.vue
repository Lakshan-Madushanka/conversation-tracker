<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowRightIcon,
    CheckIcon,
    InfoIcon,
    ShieldCheckIcon,
    SparklesIcon,
} from '@lucide/vue';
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
import { register } from '@/routes';
import type { LandingCatalogue, LandingPlan } from '@/types';

const props = defineProps<{
    catalogue: LandingCatalogue;
}>();

const freeFeatures = [
    'Unlimited Practice Sessions (manual & paste-in-order)',
    'Personal Notebooks for words, phrases & grammar notes',
    'Combined Collections index with stars, status & notes',
    'Read-aloud playback with word-by-word highlighting',
    'Spreadsheet import & full personal data export forever',
];

/**
 * Only highlight the "plus" plan when it exists among active plans and at
 * least 2 paid plans are offered—justified by its lower per-credit cost ($0.008)
 * and 3x credit capacity for regular weekly conversations.
 */
function isRecommendedPlan(plan: LandingPlan): boolean {
    return props.catalogue.plans.length >= 2 && plan.value === 'plus';
}

const formattedTopup = computed(
    () =>
        `${props.catalogue.topup.price} for ${props.catalogue.topup.credits} credits`,
);
</script>

<template>
    <section
        id="pricing"
        aria-labelledby="pricing-heading"
        class="border-b border-border/60 bg-background py-16 sm:py-24"
    >
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-primary uppercase sm:text-sm"
                >
                    Transparent Plans
                </p>
                <h2
                    id="pricing-heading"
                    class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl lg:text-4xl"
                >
                    Choose Your Plan. Start Speaking with Confidence.
                </h2>
                <p
                    class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                >
                    Begin completely free—no card needed. Add an optional
                    monthly Premium plan whenever you want AI speaking practice,
                    Smart Review, and Progress insights.
                </p>
            </div>

            <!-- 7-day card-free trial callout when Premium is offered -->
            <div
                v-if="catalogue.offered"
                class="mx-auto mt-8 flex max-w-3xl flex-col items-start justify-between gap-4 rounded-2xl border border-primary/25 bg-primary/5 p-5 sm:flex-row sm:items-center"
            >
                <div>
                    <p
                        class="inline-flex items-center gap-1.5 text-sm font-semibold text-foreground"
                    >
                        <SparklesIcon
                            class="size-4 text-primary"
                            aria-hidden="true"
                        />
                        Try Premium free for {{ catalogue.trial.days }} days
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Includes {{ catalogue.trial.credits }} AI practice
                        credits, Smart Review, and Progress—no credit card
                        required, once per account.
                    </p>
                </div>
                <Button size="sm" class="shrink-0" as-child>
                    <Link :href="register.url()">
                        Start Free Trial
                        <ArrowRightIcon aria-hidden="true" />
                    </Link>
                </Button>
            </div>

            <!-- Plans Grid: Always shows Free + Active Paid Plans (when offered) -->
            <div
                :class="[
                    'mt-10 grid gap-5',
                    catalogue.offered && catalogue.plans.length >= 3
                        ? 'md:grid-cols-2 lg:grid-cols-4'
                        : catalogue.offered && catalogue.plans.length === 2
                          ? 'md:grid-cols-3'
                          : catalogue.offered && catalogue.plans.length === 1
                            ? 'mx-auto max-w-3xl md:grid-cols-2'
                            : 'mx-auto max-w-3xl md:grid-cols-2',
                ]"
            >
                <!-- Free Forever Card -->
                <Card class="flex flex-col justify-between">
                    <CardHeader>
                        <div class="flex items-center justify-between gap-2">
                            <CardTitle class="text-lg">Free</CardTitle>
                            <Badge variant="outline">Always Free</Badge>
                        </div>
                        <CardDescription>
                            Core practice & study workspace
                        </CardDescription>
                        <p class="mt-3">
                            <span
                                class="text-3xl font-semibold text-foreground"
                            >
                                $0.00
                            </span>
                            <span class="text-sm text-muted-foreground">
                                / month
                            </span>
                        </p>
                    </CardHeader>

                    <CardContent class="flex-1 space-y-3 text-sm">
                        <ul class="space-y-2.5">
                            <li
                                v-for="feature in freeFeatures"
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
                            class="rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground"
                        >
                            Manual & AI-free. Your sessions, notebooks, and data
                            exports never lock.
                        </p>
                    </CardContent>

                    <CardFooter>
                        <Button
                            variant="outline"
                            class="min-h-11 w-full"
                            as-child
                        >
                            <Link :href="register.url()">
                                Create Free Account
                            </Link>
                        </Button>
                    </CardFooter>
                </Card>

                <!-- Active Paid Plans from PlanCatalogue -->
                <template
                    v-if="catalogue.offered && catalogue.plans.length > 0"
                >
                    <Card
                        v-for="plan in catalogue.plans"
                        :key="plan.value"
                        :class="[
                            'flex flex-col justify-between',
                            isRecommendedPlan(plan)
                                ? 'border-primary shadow-md ring-1 ring-primary/25'
                                : '',
                        ]"
                    >
                        <CardHeader>
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <CardTitle class="text-lg">
                                    {{ plan.name }}
                                </CardTitle>
                                <Badge
                                    v-if="isRecommendedPlan(plan)"
                                    variant="default"
                                >
                                    Popular
                                </Badge>
                                <Badge v-else variant="secondary">
                                    PREMIUM
                                </Badge>
                            </div>
                            <CardDescription v-if="plan.label">
                                {{ plan.label }}
                            </CardDescription>
                            <p class="mt-3">
                                <span
                                    class="text-3xl font-semibold text-foreground"
                                >
                                    {{ plan.price }}
                                </span>
                                <span class="text-sm text-muted-foreground">
                                    / month
                                </span>
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ plan.credits.toLocaleString() }} credits/mo ·
                                ${{ plan.credit_value }} per credit
                            </p>
                        </CardHeader>

                        <CardContent class="flex-1 space-y-3 text-sm">
                            <ul class="space-y-2.5">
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
                                class="rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground"
                            >
                                {{ plan.description }}
                            </p>
                        </CardContent>

                        <CardFooter class="flex flex-col items-stretch gap-2">
                            <Button
                                :variant="
                                    isRecommendedPlan(plan)
                                        ? 'default'
                                        : 'outline'
                                "
                                class="min-h-11 w-full"
                                as-child
                            >
                                <Link :href="register.url()">
                                    {{
                                        plan.configured
                                            ? `Get Started with ${plan.name}`
                                            : `Register (Free + Trial)`
                                    }}
                                </Link>
                            </Button>
                            <p
                                v-if="!plan.configured"
                                class="text-center text-[11px] text-muted-foreground"
                            >
                                Checkout opening soon — start free today.
                            </p>
                        </CardFooter>
                    </Card>
                </template>

                <!-- Honest state when no plans are currently activated -->
                <Card
                    v-else
                    class="flex flex-col justify-between border-dashed"
                >
                    <CardHeader>
                        <div class="flex items-center justify-between gap-2">
                            <CardTitle class="text-lg">Premium</CardTitle>
                            <Badge variant="secondary">Currently Paused</Badge>
                        </div>
                        <CardDescription>
                            AI Mode, Smart Review & Progress
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="flex-1 text-sm text-muted-foreground">
                        <p>
                            Paid subscriptions are currently paused by the site
                            administrator. You can create a free account today
                            and use Practice Sessions, Notebooks, Collections,
                            and Data Export right away.
                        </p>
                    </CardContent>
                    <CardFooter>
                        <Button class="min-h-11 w-full" as-child>
                            <Link :href="register.url()">
                                Start Free Account
                            </Link>
                        </Button>
                    </CardFooter>
                </Card>
            </div>

            <!-- Common Premium Benefits -->
            <div
                v-if="catalogue.offered && catalogue.common_features.length > 0"
                class="mt-8 rounded-2xl border border-border bg-card p-6"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <SparklesIcon
                        class="size-4 text-primary"
                        aria-hidden="true"
                    />
                    <h3 class="text-base font-semibold">
                        Included in every Premium plan
                    </h3>
                    <Badge variant="secondary" class="text-[10px]">
                        PREMIUM
                    </Badge>
                </div>
                <ul
                    class="mt-4 grid gap-2.5 text-sm sm:grid-cols-2 lg:grid-cols-3"
                >
                    <li
                        v-for="benefit in catalogue.common_features"
                        :key="benefit"
                        class="flex items-start gap-2"
                    >
                        <CheckIcon
                            class="mt-0.5 size-4 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <span class="text-muted-foreground">{{ benefit }}</span>
                    </li>
                </ul>
            </div>

            <!-- Honest Billing, Limits & Cancellation Rules -->
            <div
                class="mt-8 grid gap-4 rounded-2xl border border-border bg-muted/35 p-5 text-sm sm:grid-cols-2 lg:grid-cols-4"
            >
                <div class="flex items-start gap-2.5">
                    <InfoIcon
                        class="mt-0.5 size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium text-foreground">
                            Monthly credit allowance
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Plan credits renew monthly and do not roll over.
                            Optional top-ups ({{ formattedTopup }}) are offered
                            if you hit your limit.
                        </p>
                    </div>
                </div>

                <div class="flex items-start gap-2.5">
                    <ShieldCheckIcon
                        class="mt-0.5 size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium text-foreground">
                            When credits reach zero
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Only AI Mode calls pause. Your sessions, notebooks,
                            Collections, Review, and exports keep working.
                        </p>
                    </div>
                </div>

                <div class="flex items-start gap-2.5">
                    <CheckIcon
                        class="mt-0.5 size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium text-foreground">
                            Upgrade or downgrade anytime
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Upgrades apply immediately with prorated credits;
                            downgrades take effect at your next monthly renewal.
                        </p>
                    </div>
                </div>

                <div class="flex items-start gap-2.5">
                    <ShieldCheckIcon
                        class="mt-0.5 size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium text-foreground">
                            Cancel with zero lock-in
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Stripe processes card payments securely. Cancel
                            anytime—your Free tools and data stay yours.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
