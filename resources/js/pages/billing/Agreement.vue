<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeftIcon, CheckCircle2Icon } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { store as acceptAgreement } from '@/routes/agreement';
import { index as plansIndex } from '@/routes/plans';

defineOptions({ layout: AppLayout });

const props = defineProps<{
    /** The agreement version a submission would accept. */
    version: string;
    /** Whether this exact version is already on record. */
    accepted: boolean;
}>();

const form = useForm({ accepted: false });

const acceptedOn = computed(() =>
    props.accepted ? 'You have accepted this version.' : null,
);

function accept(): void {
    form.post(acceptAgreement.url(), { preserveScroll: true });
}
</script>

<template>
    <div class="mx-auto max-w-3xl">
        <Head title="Premium agreement" />

        <Button variant="ghost" as-child class="mb-4 -ml-2">
            <Link :href="plansIndex.url()">
                <ArrowLeftIcon aria-hidden="true" />
                Plans
            </Link>
        </Button>

        <PageHeader
            title="Premium agreement"
            description="The terms that apply when you start the trial or subscribe."
        />

        <Alert v-if="acceptedOn" class="mb-4">
            <CheckCircle2Icon aria-hidden="true" />
            <AlertTitle>{{ acceptedOn }}</AlertTitle>
            <AlertDescription>
                Version {{ version }} is on record. Accepting the same version
                again changes nothing.
            </AlertDescription>
        </Alert>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">
                    Premium membership terms
                </CardTitle>
                <CardDescription>
                    Version {{ version }}. Plain language, no surprises.
                </CardDescription>
            </CardHeader>

            <CardContent class="space-y-4 text-sm leading-relaxed">
                <section aria-labelledby="agreement-trial-heading">
                    <h2
                        id="agreement-trial-heading"
                        class="font-semibold text-foreground"
                    >
                        The free trial
                    </h2>
                    <p class="mt-1 text-muted-foreground">
                        The trial lasts seven days, needs no card, and can be
                        used once per account. It includes 250 trial credits.
                        When it ends without a subscription, Review, Progress
                        and AI Mode lock. Your sessions, notebooks, Collections
                        and export stay available.
                    </p>
                </section>

                <section aria-labelledby="agreement-plans-heading">
                    <h2
                        id="agreement-plans-heading"
                        class="font-semibold text-foreground"
                    >
                        Plans and billing
                    </h2>
                    <p class="mt-1 text-muted-foreground">
                        A plan renews every month at the price shown on the
                        Plans screen until you cancel. Payment is taken by
                        Stripe through its own secure page; this app never sees
                        or stores card details. Upgrades are prorated and take
                        effect at once. Downgrades are scheduled for the next
                        renewal.
                    </p>
                </section>

                <section aria-labelledby="agreement-cancel-heading">
                    <h2
                        id="agreement-cancel-heading"
                        class="font-semibold text-foreground"
                    >
                        Cancelling
                    </h2>
                    <p class="mt-1 text-muted-foreground">
                        You may cancel at any time. Access continues until the
                        end of the period you already paid for, and no refund is
                        given for the remaining days. You can undo a
                        cancellation while that period is still running.
                    </p>
                </section>

                <section aria-labelledby="agreement-credits-heading">
                    <h2
                        id="agreement-credits-heading"
                        class="font-semibold text-foreground"
                    >
                        Credits
                    </h2>
                    <p class="mt-1 text-muted-foreground">
                        AI-assisted parts of Premium use credits. Plan credits
                        are granted each billing period and do not roll over;
                        top-up credits expire at the end of the period they were
                        bought for. Subscribing during the trial ends the trial
                        at once and forfeits its remaining credits.
                    </p>
                </section>

                <section aria-labelledby="agreement-changes-heading">
                    <h2
                        id="agreement-changes-heading"
                        class="font-semibold text-foreground"
                    >
                        Changes to these terms
                    </h2>
                    <p class="mt-1 text-muted-foreground">
                        When the terms change, the version changes with them.
                        Your acceptance covers the version you accepted, and a
                        new version is shown before the next trial or checkout.
                    </p>
                </section>
            </CardContent>
        </Card>

        <Card class="mt-4">
            <CardContent class="pt-6">
                <form class="space-y-3" @submit.prevent="accept">
                    <div class="flex items-start gap-3">
                        <Checkbox
                            id="agreement-accepted"
                            v-model="form.accepted"
                            class="mt-0.5"
                            :aria-invalid="Boolean(form.errors.accepted)"
                        />
                        <Label
                            for="agreement-accepted"
                            class="text-sm leading-snug font-normal"
                        >
                            I have read and accept version {{ version }} of the
                            Premium agreement.
                        </Label>
                    </div>
                    <p
                        v-if="form.errors.accepted"
                        class="text-sm text-destructive"
                    >
                        {{ form.errors.accepted }}
                    </p>

                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" :disabled="form.processing">
                            Accept and continue
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="plansIndex.url()">Back to plans</Link>
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
