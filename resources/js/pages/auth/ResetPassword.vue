<script setup lang="ts">
import { ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import AuthErrors from '@/components/AuthErrors.vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import TurnstileWidget from '@/components/TurnstileWidget.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { store as passwordStore } from '@/routes/password';

defineOptions({ layout: AuthLayout });

const props = defineProps<{
    /** The address the reset link was sent to. */
    email: string;
    /** The single-use token carried by the link. */
    token: string;
}>();

const turnstileSiteKey = usePage().props.turnstile.site_key;
const turnstile = ref<{ reset: () => void } | null>(null);

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
    'cf-turnstile-response': '',
});

function submit(): void {
    form.post(passwordStore.url(), {
        onError: () => {
            form.reset('password', 'password_confirmation');
            turnstile.value?.reset();
        },
    });
}
</script>

<template>
    <Head title="Choose a new password" />

    <div class="mb-6 space-y-1">
        <h1 class="text-xl font-semibold tracking-tight">
            Choose a new password
        </h1>
        <p class="text-sm text-muted-foreground">
            Signing in with it will end any other signed-in devices.
        </p>
    </div>

    <AuthErrors :errors="form.errors" class="mb-4" />

    <form class="space-y-4" @submit.prevent="submit">
        <input type="hidden" name="token" :value="form.token" />

        <div class="space-y-1.5">
            <Label for="email">Email</Label>
            <Input
                id="email"
                v-model="form.email"
                type="email"
                autocomplete="username"
                required
                :aria-invalid="Boolean(form.errors.email)"
                :aria-describedby="
                    form.errors.email ? 'email-error' : undefined
                "
            />
            <AuthFieldError id="email-error" :message="form.errors.email" />
        </div>

        <div class="space-y-1.5">
            <Label for="password">New password</Label>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="new-password"
                required
                :aria-invalid="Boolean(form.errors.password)"
                :aria-describedby="
                    form.errors.password ? 'password-error' : 'password-hint'
                "
            />
            <p id="password-hint" class="text-xs text-muted-foreground">
                Use a strong password you don’t use anywhere else.
            </p>
            <AuthFieldError
                id="password-error"
                :message="form.errors.password"
            />
        </div>

        <div class="space-y-1.5">
            <Label for="password_confirmation">Confirm new password</Label>
            <Input
                id="password_confirmation"
                v-model="form.password_confirmation"
                type="password"
                autocomplete="new-password"
                required
                :aria-invalid="Boolean(form.errors.password_confirmation)"
                :aria-describedby="
                    form.errors.password_confirmation
                        ? 'password-confirmation-error'
                        : undefined
                "
            />
            <AuthFieldError
                id="password-confirmation-error"
                :message="form.errors.password_confirmation"
            />
        </div>

        <TurnstileWidget
            v-if="turnstileSiteKey"
            ref="turnstile"
            :site-key="turnstileSiteKey"
            @update:token="form['cf-turnstile-response'] = $event ?? ''"
        />

        <Button
            type="submit"
            size="lg"
            class="h-11 w-full"
            :disabled="form.processing"
        >
            Reset password
        </Button>
    </form>
</template>
