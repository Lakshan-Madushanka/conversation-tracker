<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthErrors from '@/components/AuthErrors.vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import ThrottleCountdown from '@/components/ThrottleCountdown.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useMergedFormErrors, useThrottleCountdown } from '@/lib/throttle';
import { cancel, store } from '@/routes/two-factor/challenge';

defineOptions({ layout: AuthLayout });

defineProps<{
    /** The result of a redirect, such as an expired attempt. */
    status?: string | null;
}>();

type ChallengeMode = 'code' | 'recovery';

const mode = ref<ChallengeMode>('code');

const form = useForm({
    code: '',
    recovery_code: '',
});

const {
    active: throttleActive,
    label: throttleLabel,
    appliesTo,
} = useThrottleCountdown();

const errors = useMergedFormErrors(form);

/** Either code field can be the one the limiter parked. */
const throttled = computed(
    () => appliesTo('code') || appliesTo('recovery_code'),
);

function chooseMode(next: ChallengeMode): void {
    mode.value = next;
    form.clearErrors();

    if (next === 'code') {
        form.recovery_code = '';
    } else {
        form.code = '';
    }
}

function submit(): void {
    if (mode.value === 'code') {
        form.recovery_code = '';
    } else {
        form.code = '';
    }

    form.post(store.url(), {
        onError: () => {
            if (mode.value === 'code') {
                form.reset('code');
            } else {
                form.reset('recovery_code');
            }
        },
    });
}

function cancelSignIn(): void {
    router.post(cancel.url());
}
</script>

<template>
    <Head title="Two-factor authentication" />

    <div class="mb-6 space-y-1">
        <h1 class="text-xl font-semibold tracking-tight">Confirm it’s you</h1>
        <p class="text-sm text-muted-foreground">
            Your password was correct. Enter the code from your authenticator
            app, or use one of your recovery codes.
        </p>
    </div>

    <p
        v-if="status"
        role="status"
        class="mb-4 rounded-lg bg-muted px-3 py-2 text-sm"
    >
        {{ status }}
    </p>

    <AuthErrors :errors="errors" class="mb-4" />

    <form class="space-y-4" @submit.prevent="submit">
        <div
            class="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1"
            role="group"
            aria-label="Choose how to confirm"
        >
            <Button
                type="button"
                :variant="mode === 'code' ? 'secondary' : 'ghost'"
                :aria-pressed="mode === 'code'"
                @click="chooseMode('code')"
            >
                Authenticator code
            </Button>
            <Button
                type="button"
                :variant="mode === 'recovery' ? 'secondary' : 'ghost'"
                :aria-pressed="mode === 'recovery'"
                @click="chooseMode('recovery')"
            >
                Recovery code
            </Button>
        </div>

        <div v-if="mode === 'code'" class="space-y-1.5">
            <Label for="code">Six-digit code</Label>
            <Input
                id="code"
                v-model="form.code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                autocapitalize="off"
                spellcheck="false"
                maxlength="6"
                required
                autofocus
                :aria-invalid="Boolean(errors.code)"
                :aria-describedby="errors.code ? 'code-error' : 'code-hint'"
            />
            <p id="code-hint" class="text-xs text-muted-foreground">
                Codes change every 30 seconds.
            </p>
            <AuthFieldError id="code-error" :message="errors.code" />
        </div>

        <div v-else class="space-y-1.5">
            <Label for="recovery-code">Recovery code</Label>
            <Input
                id="recovery-code"
                v-model="form.recovery_code"
                type="text"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
                required
                autofocus
                :aria-invalid="Boolean(errors.recovery_code)"
                :aria-describedby="
                    errors.recovery_code
                        ? 'recovery-code-error'
                        : 'recovery-code-hint'
                "
            />
            <p id="recovery-code-hint" class="text-xs text-muted-foreground">
                Enter one of the codes you saved when you turned on two-factor.
                Each code works once.
            </p>
            <AuthFieldError
                id="recovery-code-error"
                :message="errors.recovery_code"
            />
        </div>

        <ThrottleCountdown :active="throttleActive" :label="throttleLabel" />

        <Button
            type="submit"
            size="lg"
            class="h-11 w-full"
            :disabled="form.processing || throttled"
        >
            Continue
        </Button>
    </form>

    <div class="mt-6 text-center">
        <Button
            type="button"
            variant="link"
            class="text-sm text-muted-foreground"
            :disabled="form.processing"
            @click="cancelSignIn"
        >
            Cancel and sign in again
        </Button>
    </div>
</template>
