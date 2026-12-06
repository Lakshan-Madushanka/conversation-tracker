<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import AuthErrors from '@/components/AuthErrors.vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { store as confirmStore } from '@/routes/password/confirm';

defineOptions({ layout: AuthLayout });

const form = useForm({ password: '' });

function submit(): void {
    form.post(confirmStore.url(), {
        onError: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Confirm password" />

    <div class="mb-6 space-y-1">
        <h1 class="text-xl font-semibold tracking-tight">
            Confirm your password
        </h1>
        <p class="text-sm text-muted-foreground">
            For your security, enter your password to continue.
        </p>
    </div>

    <AuthErrors :errors="form.errors" class="mb-4" />

    <form class="space-y-4" @submit.prevent="submit">
        <div class="space-y-1.5">
            <Label for="password">Password</Label>
            <Input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="current-password"
                required
                :aria-invalid="Boolean(form.errors.password)"
                :aria-describedby="
                    form.errors.password ? 'password-error' : undefined
                "
            />
            <AuthFieldError
                id="password-error"
                :message="form.errors.password"
            />
        </div>

        <Button
            type="submit"
            size="lg"
            class="h-11 w-full"
            :disabled="form.processing"
        >
            Confirm
        </Button>
    </form>
</template>
