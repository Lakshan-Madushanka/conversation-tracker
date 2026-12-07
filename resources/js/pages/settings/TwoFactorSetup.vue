<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeftIcon, ShieldCheckIcon } from '@lucide/vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { security as securityRoute } from '@/routes/settings';
import { confirm } from '@/routes/settings/security/two-factor';
import {
    cancel as cancelSetup,
    store as startSetup,
} from '@/routes/settings/security/two-factor/setup';
import type { TwoFactorStatus } from '@/types';

defineOptions({ layout: [AppLayout, SettingsLayout] });

const props = defineProps<{
    has_password: boolean;
    two_factor: TwoFactorStatus;
    secret: string | null;
    qr_code: string | null;
    status?: string | null;
}>();

const startForm = useForm({ current_password: '' });

const confirmForm = useForm({ code: '' });

const cancelling = ref(false);

const pending = computed(
    () => props.two_factor.pending && props.secret !== null,
);

function begin(): void {
    startForm.post(startSetup.url(), {
        onSuccess: () => startForm.reset(),
    });
}

function confirmSetup(): void {
    confirmForm.post(confirm.url(), {
        onError: () => confirmForm.reset('code'),
    });
}

function cancel(): void {
    cancelling.value = true;

    router.delete(cancelSetup.url(), {
        onFinish: () => {
            cancelling.value = false;
        },
    });
}
</script>

<template>
    <div class="min-w-0 space-y-4">
        <Head title="Two-factor authentication" />

        <Button variant="ghost" size="sm" as-child class="-ml-2">
            <Link :href="securityRoute.url()">
                <ArrowLeftIcon aria-hidden="true" />
                Back to security
            </Link>
        </Button>

        <p
            v-if="props.status"
            role="status"
            class="rounded-lg bg-muted px-3 py-2 text-sm break-words"
        >
            {{ props.status }}
        </p>

        <Card v-if="pending">
            <CardHeader>
                <CardTitle class="text-base">
                    Set up your authenticator app
                </CardTitle>
                <CardDescription>
                    Scan the QR code with an authenticator app such as
                    1Password, Authy or Google Authenticator, then enter the
                    six-digit code it shows. Two-factor turns on only after the
                    code is accepted.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-6">
                <div
                    class="flex flex-col items-start gap-6 sm:flex-row sm:items-center"
                >
                    <img
                        v-if="props.qr_code"
                        :src="props.qr_code"
                        alt="QR code for setting up two-factor authentication"
                        class="size-48 shrink-0 rounded-lg bg-white p-2"
                        width="192"
                        height="192"
                    />

                    <div class="min-w-0 space-y-2">
                        <p class="text-sm font-medium">Can’t scan the code?</p>
                        <p class="text-sm text-muted-foreground">
                            Enter this key in your app instead:
                        </p>
                        <code
                            class="block rounded-lg bg-muted px-3 py-2 font-mono text-sm break-words"
                        >
                            {{ props.secret }}
                        </code>
                    </div>
                </div>

                <form
                    class="max-w-sm space-y-3 border-t pt-6"
                    @submit.prevent="confirmSetup"
                >
                    <div class="space-y-1.5">
                        <Label for="confirm-code">Six-digit code</Label>
                        <Input
                            id="confirm-code"
                            v-model="confirmForm.code"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            autocapitalize="off"
                            spellcheck="false"
                            maxlength="6"
                            required
                            :aria-invalid="Boolean(confirmForm.errors.code)"
                            :aria-describedby="
                                confirmForm.errors.code
                                    ? 'confirm-code-error'
                                    : 'confirm-code-hint'
                            "
                        />
                        <p
                            id="confirm-code-hint"
                            class="text-xs text-muted-foreground"
                        >
                            This proves the app is working before two-factor is
                            turned on.
                        </p>
                        <AuthFieldError
                            id="confirm-code-error"
                            :message="confirmForm.errors.code"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            type="submit"
                            :disabled="confirmForm.processing"
                        >
                            Turn on two-factor
                        </Button>

                        <AlertDialog>
                            <AlertDialogTrigger as-child>
                                <Button
                                    type="button"
                                    variant="outline"
                                    :disabled="cancelling"
                                >
                                    Cancel setup
                                </Button>
                            </AlertDialogTrigger>

                            <AlertDialogContent>
                                <AlertDialogHeader>
                                    <AlertDialogTitle>
                                        Cancel two-factor setup?
                                    </AlertDialogTitle>
                                    <AlertDialogDescription>
                                        The key you just scanned will stop
                                        working. You can start setup again at
                                        any time.
                                    </AlertDialogDescription>
                                </AlertDialogHeader>

                                <AlertDialogFooter>
                                    <AlertDialogCancel>
                                        Keep setting up
                                    </AlertDialogCancel>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        :disabled="cancelling"
                                        @click="cancel"
                                    >
                                        Cancel setup
                                    </Button>
                                </AlertDialogFooter>
                            </AlertDialogContent>
                        </AlertDialog>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Card v-else>
            <CardHeader>
                <CardTitle class="text-base">
                    Turn on two-factor authentication
                </CardTitle>
                <CardDescription>
                    Two-factor adds a second step to sign-in. After your
                    password you enter a code from an authenticator app, so a
                    stolen password alone cannot open your account. You will
                    also get one-time recovery codes for a lost device.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="max-w-sm space-y-3" @submit.prevent="begin">
                    <div v-if="props.has_password" class="space-y-1.5">
                        <Label for="setup-password">Current password</Label>
                        <Input
                            id="setup-password"
                            v-model="startForm.current_password"
                            type="password"
                            autocomplete="current-password"
                            required
                            :aria-invalid="
                                Boolean(startForm.errors.current_password)
                            "
                            :aria-describedby="
                                startForm.errors.current_password
                                    ? 'setup-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="setup-password-error"
                            :message="startForm.errors.current_password"
                        />
                    </div>

                    <p
                        v-else
                        class="flex items-start gap-2 text-sm text-muted-foreground"
                    >
                        <ShieldCheckIcon
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        You sign in with a connected account, so your signed-in
                        session and the code you confirm are the proof.
                    </p>

                    <Button type="submit" :disabled="startForm.processing">
                        Set up two-factor
                    </Button>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
