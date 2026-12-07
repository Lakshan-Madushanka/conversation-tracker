<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { LaptopIcon, LogOutIcon, ShieldCheckIcon } from '@lucide/vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { relativeTime } from '@/lib/format';
import { password as passwordRoute } from '@/routes/settings/security';
import {
    destroy as destroySession,
    destroyOthers as destroyOtherSessions,
} from '@/routes/settings/security/sessions';
import type { ActiveSession } from '@/types';

defineOptions({ layout: [AppLayout, SettingsLayout] });

const props = defineProps<{
    sessions: ActiveSession[];
    status?: string | null;
}>();

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const otherSessions = computed(() =>
    props.sessions.filter((session) => !session.is_current),
);

const revoking = ref<string | null>(null);

const signingOutOthers = ref(false);

const confirmingSignOutOthers = ref(false);

function savePassword(): void {
    passwordForm.patch(passwordRoute.url(), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
}

function revoke(session: ActiveSession): void {
    revoking.value = session.id;

    router.delete(destroySession.url(session.id), {
        preserveScroll: true,
        onFinish: () => {
            revoking.value = null;
        },
    });
}

function signOutOthers(): void {
    signingOutOthers.value = true;
    confirmingSignOutOthers.value = false;

    router.delete(destroyOtherSessions.url(), {
        preserveScroll: true,
        onFinish: () => {
            signingOutOthers.value = false;
        },
    });
}
</script>

<template>
    <div class="min-w-0 space-y-4">
        <Head title="Security" />

        <p
            v-if="props.status"
            role="status"
            class="rounded-lg bg-muted px-3 py-2 text-sm break-words"
        >
            {{ props.status }}
        </p>

        <!-- Password -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Password</CardTitle>
                <CardDescription>
                    Changing your password signs out every other device and
                    stops remembered sign-ins elsewhere. This device stays
                    signed in.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-3" @submit.prevent="savePassword">
                    <div class="space-y-1.5">
                        <Label for="current-password">Current password</Label>
                        <Input
                            id="current-password"
                            v-model="passwordForm.current_password"
                            type="password"
                            autocomplete="current-password"
                            required
                            :aria-invalid="
                                Boolean(passwordForm.errors.current_password)
                            "
                            :aria-describedby="
                                passwordForm.errors.current_password
                                    ? 'current-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="current-password-error"
                            :message="passwordForm.errors.current_password"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="new-password">New password</Label>
                        <Input
                            id="new-password"
                            v-model="passwordForm.password"
                            type="password"
                            autocomplete="new-password"
                            required
                            :aria-invalid="
                                Boolean(passwordForm.errors.password)
                            "
                            :aria-describedby="
                                passwordForm.errors.password
                                    ? 'new-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="new-password-error"
                            :message="passwordForm.errors.password"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="confirm-password">
                            Confirm new password
                        </Label>
                        <Input
                            id="confirm-password"
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            required
                            :aria-invalid="
                                Boolean(
                                    passwordForm.errors.password_confirmation,
                                )
                            "
                            :aria-describedby="
                                passwordForm.errors.password_confirmation
                                    ? 'confirm-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="confirm-password-error"
                            :message="passwordForm.errors.password_confirmation"
                        />
                    </div>

                    <Button type="submit" :disabled="passwordForm.processing">
                        Change password
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Active sessions -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Active sessions</CardTitle>
                <CardDescription>
                    Devices signed in to this account. Revoke a device you do
                    not recognise; it must sign in again.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <ul
                    v-if="props.sessions.length > 0"
                    class="divide-y divide-border"
                >
                    <li
                        v-for="session in props.sessions"
                        :key="session.id"
                        class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <LaptopIcon
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <div class="min-w-0 space-y-0.5">
                                <p
                                    class="flex flex-wrap items-center gap-2 text-sm font-medium break-words"
                                >
                                    {{ session.device }}
                                    <Badge
                                        v-if="session.is_current"
                                        variant="secondary"
                                    >
                                        This device
                                    </Badge>
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    <span v-if="session.ip_address">
                                        {{ session.ip_address }} ·
                                    </span>
                                    Active
                                    {{ relativeTime(session.last_active_at) }}
                                </p>
                            </div>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="shrink-0"
                            :disabled="revoking === session.id"
                            @click="revoke(session)"
                        >
                            {{
                                session.is_current
                                    ? 'Sign out this device'
                                    : 'Revoke'
                            }}
                        </Button>
                    </li>
                </ul>

                <p v-else class="text-sm text-muted-foreground">
                    There are no active sessions.
                </p>

                <div v-if="otherSessions.length > 0" class="border-t pt-4">
                    <Dialog v-model:open="confirmingSignOutOthers">
                        <DialogTrigger as-child>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="signingOutOthers"
                            >
                                <LogOutIcon aria-hidden="true" />
                                Sign out all other sessions
                            </Button>
                        </DialogTrigger>

                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>
                                    Sign out every other device?
                                </DialogTitle>
                                <DialogDescription>
                                    All devices except this one will need to
                                    sign in again. This device stays signed in.
                                </DialogDescription>
                            </DialogHeader>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="confirmingSignOutOthers = false"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="button"
                                    :disabled="signingOutOthers"
                                    @click="signOutOthers"
                                >
                                    Sign out other devices
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                </div>

                <p v-else class="text-xs text-muted-foreground">
                    No other devices are signed in.
                </p>
            </CardContent>
        </Card>

        <!-- Connected accounts (Step 7) and two-factor (Step 8) join this
             screen as their own cards once those steps are built. -->
        <Card>
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-base">
                    <ShieldCheckIcon
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    More sign-in options
                </CardTitle>
                <CardDescription>
                    Connected accounts and two-factor authentication are coming
                    soon.
                </CardDescription>
            </CardHeader>
        </Card>
    </div>
</template>
