<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthErrors from '@/components/AuthErrors.vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import ThrottleCountdown from '@/components/ThrottleCountdown.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useMergedFormErrors, useThrottleCountdown } from '@/lib/throttle';
import { login } from '@/routes';
import { email as passwordEmail } from '@/routes/password';

defineOptions({ layout: AuthLayout });

defineProps<{
    /** Confirms a request was received without naming the account. */
    status?: string | null;
}>();

const turnstileSiteKey = usePage().props.turnstile.site_key;
const turnstile = ref<{ reset: () => void } | null>(null);

const form = useForm({
    email: '',
    'cf-turnstile-response': '',
});

const { active: throttleActive, label: throttleLabel } = useThrottleCountdown();

const errors = useMergedFormErrors(form);

function submit(): void {
    form.post(passwordEmail.url(), {
        onError: () => turnstile.value?.reset(),
    });
}
</script>

<template>
    <Head title="Forgot password" />

    <div class="mb-6 space-y-1">
        <h1 class="text-xl font-semibold tracking-tight">Forgot password?</h1>
        <p class="text-sm text-muted-foreground">
            Enter your email and we’ll send a link to choose a new password.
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
        <div class="space-y-1.5">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="username"
                required
                :aria-invalid="Boolean(errors.email)"
                :aria-describedby="errors.email ? 'email-error' : undefined"
            />
            <AuthFieldError id="email-error" :message="errors.email" />
        </div>

        <TurnstileWidget
            v-if="turnstileSiteKey"
            ref="turnstile"
            :site-key="turnstileSiteKey"
            @update:token="form['cf-turnstile-response'] = $event ?? ''"
        />

        <ThrottleCountdown :active="throttleActive" :label="throttleLabel" />

        <Button
            type="submit"
            size="lg"
            class="h-11 w-full"
            :disabled="form.processing || throttleActive"
        >
            Email password reset link
        </Button>
    </form>

    <p class="mt-6 text-center text-sm text-muted-foreground">
        Remembered it?
        <Link
            :href="login.url()"
            class="font-medium text-primary hover:underline focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
        >
            Back to sign in
        </Link>
    </p>
</template>
