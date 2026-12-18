<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthErrors from '@/components/AuthErrors.vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import DevSignInPanel from '@/components/DevSignInPanel.vue';
import SocialSignInButtons from '@/components/SocialSignInButtons.vue';
import ThrottleCountdown from '@/components/ThrottleCountdown.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useMergedFormErrors, useThrottleCountdown } from '@/lib/throttle';
import { register } from '@/routes';
import { store as loginStore } from '@/routes/login';
import { request as passwordRequest } from '@/routes/password';
import type { DevLoginAccount } from '@/types';

defineOptions({ layout: AuthLayout });

defineProps<{
    /** The result of a redirect, such as a completed password reset. */
    status?: string | null;
    /** The local-only developer panel; null outside local development. */
    dev_login: {
        login_url: string;
        accounts: DevLoginAccount[];
        default_account_id: number | null;
    } | null;
}>();

const turnstileSiteKey = usePage().props.turnstile.site_key;
const turnstile = ref<{ reset: () => void } | null>(null);

const form = useForm({
    email: '',
    password: '',
    remember: false,
    'cf-turnstile-response': '',
});

const { active: throttleActive, label: throttleLabel } = useThrottleCountdown();

const errors = useMergedFormErrors(form);

function submit(): void {
    form.post(loginStore.url(), {
        onError: () => {
            form.reset('password');
            turnstile.value?.reset();
        },
    });
}
</script>

<template>
    <Head title="Sign in" />

    <div class="mb-6 space-y-1">
        <h1 class="text-xl font-semibold tracking-tight">Sign in</h1>
        <p class="text-sm text-muted-foreground">
            Continue your speaking practice.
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

        <div class="space-y-1.5">
            <div class="flex items-center justify-between gap-2">
                <Label for="password">Password</Label>
                <Link
                    :href="passwordRequest.url()"
                    class="text-sm font-medium text-primary hover:underline focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    Forgot password?
                </Link>
            </div>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="current-password"
                required
                :aria-invalid="Boolean(errors.password)"
                :aria-describedby="
                    errors.password ? 'password-error' : undefined
                "
            />
            <AuthFieldError id="password-error" :message="errors.password" />
        </div>

        <div class="flex items-center gap-2">
            <Checkbox
                id="remember"
                :model-value="form.remember"
                @update:model-value="form.remember = $event === true"
            />
            <Label for="remember" class="font-normal">Remember me</Label>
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
            Sign in
        </Button>
    </form>

    <SocialSignInButtons class="mt-6" />

    <DevSignInPanel
        v-if="dev_login"
        :login-url="dev_login.login_url"
        :accounts="dev_login.accounts"
        :default-account-id="dev_login.default_account_id"
    />

    <p class="mt-6 text-center text-sm text-muted-foreground">
        New here?
        <Link
            :href="register.url()"
            class="font-medium text-primary hover:underline focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
        >
            Create an account
        </Link>
    </p>
</template>
