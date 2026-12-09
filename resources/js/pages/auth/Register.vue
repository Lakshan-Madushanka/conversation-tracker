<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthErrors from '@/components/AuthErrors.vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import SocialSignInButtons from '@/components/SocialSignInButtons.vue';
import ThrottleCountdown from '@/components/ThrottleCountdown.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useMergedFormErrors, useThrottleCountdown } from '@/lib/throttle';
import { login } from '@/routes';
import { store as registerStore } from '@/routes/register';

defineOptions({ layout: AuthLayout });

const turnstileSiteKey = usePage().props.turnstile.site_key;
const turnstile = ref<{ reset: () => void } | null>(null);

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    'cf-turnstile-response': '',
});

const { active: throttleActive, label: throttleLabel } = useThrottleCountdown();

const errors = useMergedFormErrors(form);

function submit(): void {
    form.post(registerStore.url(), {
        onError: () => turnstile.value?.reset(),
    });
}
</script>

<template>
    <Head title="Create account" />

    <div class="mb-6 space-y-1">
        <h1 class="text-xl font-semibold tracking-tight">
            Create your account
        </h1>
        <p class="text-sm text-muted-foreground">
            Your conversations and reviews stay with you, on every device.
        </p>
    </div>

    <AuthErrors :errors="errors" class="mb-4" />

    <form class="space-y-4" @submit.prevent="submit">
        <div class="space-y-1.5">
            <Label for="name">Name</Label>
            <Input
                id="name"
                v-model="form.name"
                type="text"
                autocomplete="name"
                required
                :aria-invalid="Boolean(errors.name)"
                :aria-describedby="errors.name ? 'name-error' : undefined"
            />
            <AuthFieldError id="name-error" :message="errors.name" />
        </div>

        <div class="space-y-1.5">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="email"
                required
                :aria-invalid="Boolean(errors.email)"
                :aria-describedby="errors.email ? 'email-error' : undefined"
            />
            <AuthFieldError id="email-error" :message="errors.email" />
        </div>

        <div class="space-y-1.5">
            <Label for="password">Password</Label>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="new-password"
                required
                :aria-invalid="Boolean(errors.password)"
                :aria-describedby="
                    errors.password ? 'password-error' : 'password-hint'
                "
            />
            <p id="password-hint" class="text-xs text-muted-foreground">
                Use a strong password you don’t use anywhere else.
            </p>
            <AuthFieldError id="password-error" :message="errors.password" />
        </div>

        <div class="space-y-1.5">
            <Label for="password_confirmation">Confirm password</Label>
            <Input
                id="password_confirmation"
                v-model="form.password_confirmation"
                type="password"
                autocomplete="new-password"
                required
                :aria-invalid="Boolean(errors.password_confirmation)"
                :aria-describedby="
                    errors.password_confirmation
                        ? 'password-confirmation-error'
                        : undefined
                "
            />
            <AuthFieldError
                id="password-confirmation-error"
                :message="errors.password_confirmation"
            />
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
            Create account
        </Button>
    </form>

    <SocialSignInButtons class="mt-6" />

    <p class="mt-6 text-center text-sm text-muted-foreground">
        Already registered?
        <Link
            :href="login.url()"
            class="font-medium text-primary hover:underline focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
        >
            Sign in
        </Link>
    </p>
</template>
