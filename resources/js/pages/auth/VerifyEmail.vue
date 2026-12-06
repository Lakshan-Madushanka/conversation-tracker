<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { logout } from '@/routes';
import { send as verificationSend } from '@/routes/verification';

defineOptions({ layout: AuthLayout });

defineProps<{
    /** "verification-link-sent" once a new link has gone out. */
    status?: string | null;
}>();

const email = usePage().props.auth.user?.email;

const resend = useForm({});
const signOut = useForm({});
</script>

<template>
    <Head title="Verify your email" />

    <div class="mb-6 space-y-2">
        <h1 class="text-xl font-semibold tracking-tight">Confirm your email</h1>
        <p class="text-sm text-muted-foreground">
            We sent a link to
            <span class="font-medium text-foreground">{{ email }}</span
            >. Open it to unlock your practice.
        </p>
    </div>

    <p
        v-if="status === 'verification-link-sent'"
        role="status"
        class="mb-4 rounded-lg bg-muted px-3 py-2 text-sm"
    >
        A new verification link has been sent.
    </p>
    <p
        v-else-if="status"
        role="status"
        class="mb-4 rounded-lg bg-muted px-3 py-2 text-sm"
    >
        {{ status }}
    </p>

    <div class="space-y-3">
        <Button
            type="button"
            size="lg"
            class="h-11 w-full"
            :disabled="resend.processing"
            @click="resend.post(verificationSend.url())"
        >
            Resend verification email
        </Button>

        <Button
            type="button"
            variant="outline"
            size="lg"
            class="h-11 w-full"
            :disabled="signOut.processing"
            @click="signOut.post(logout.url())"
        >
            Sign out
        </Button>
    </div>

    <p class="mt-6 text-center text-xs text-muted-foreground">
        Wrong address? Sign out and create the account again with the right one.
    </p>
</template>
