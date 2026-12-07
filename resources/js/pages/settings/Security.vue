<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { LaptopIcon, LogOutIcon } from '@lucide/vue';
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
import { set as setPasswordRoute } from '@/routes/settings/security/password';
import {
    connect as connectSocial,
    disconnect as disconnectSocial,
} from '@/routes/settings/security/social';
import {
    destroy as destroySession,
    destroyOthers as destroyOtherSessions,
} from '@/routes/settings/security/sessions';
import type { ActiveSession, ConnectedSocialAccount } from '@/types';

defineOptions({ layout: [AppLayout, SettingsLayout] });

const props = defineProps<{
    has_password: boolean;
    social_accounts: ConnectedSocialAccount[];
    sessions: ActiveSession[];
    status?: string | null;
}>();

const page = usePage();

const providerError = computed(() => page.props.errors.provider);

const providerRows = computed(() =>
    page.props.social.providers.map((provider) => ({
        ...provider,
        account:
            props.social_accounts.find(
                (account) => account.provider === provider.key,
            ) ?? null,
    })),
);

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const firstPasswordForm = useForm({
    password: '',
    password_confirmation: '',
});

const otherSessions = computed(() =>
    props.sessions.filter((session) => !session.is_current),
);

const revoking = ref<string | null>(null);

const signingOutOthers = ref(false);

const confirmingSignOutOthers = ref(false);

const providerToDisconnect = ref<ConnectedSocialAccount | null>(null);

const disconnecting = ref(false);

const disconnectDialogOpen = computed({
    get: () => providerToDisconnect.value !== null,
    set: (open: boolean) => {
        if (!open) {
            providerToDisconnect.value = null;
        }
    },
});

function savePassword(): void {
    passwordForm.patch(passwordRoute.url(), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
}

function addPassword(): void {
    firstPasswordForm.patch(setPasswordRoute.url(), {
        preserveScroll: true,
        onSuccess: () => firstPasswordForm.reset(),
    });
}

function openDisconnect(account: ConnectedSocialAccount | null): void {
    providerToDisconnect.value = account;
}

function disconnect(): void {
    const account = providerToDisconnect.value;

    if (account === null) {
        return;
    }

    disconnecting.value = true;

    router.delete(disconnectSocial.url(account.provider), {
        preserveScroll: true,
        onFinish: () => {
            disconnecting.value = false;
            providerToDisconnect.value = null;
        },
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

        <!-- Password, or the first password for a social-only account. -->
        <Card v-if="props.has_password">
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

        <Card v-else>
            <CardHeader>
                <CardTitle class="text-base">Add a password</CardTitle>
                <CardDescription>
                    You sign in with a connected account. Adding a password lets
                    you sign in with your email too, and disconnect the account
                    later if you choose.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-3" @submit.prevent="addPassword">
                    <div class="space-y-1.5">
                        <Label for="first-password">Password</Label>
                        <Input
                            id="first-password"
                            v-model="firstPasswordForm.password"
                            type="password"
                            autocomplete="new-password"
                            required
                            :aria-invalid="
                                Boolean(firstPasswordForm.errors.password)
                            "
                            :aria-describedby="
                                firstPasswordForm.errors.password
                                    ? 'first-password-error'
                                    : 'first-password-hint'
                            "
                        />
                        <p
                            id="first-password-hint"
                            class="text-xs text-muted-foreground"
                        >
                            Use a strong password you don’t use anywhere else.
                        </p>
                        <AuthFieldError
                            id="first-password-error"
                            :message="firstPasswordForm.errors.password"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="first-password-confirmation">
                            Confirm password
                        </Label>
                        <Input
                            id="first-password-confirmation"
                            v-model="firstPasswordForm.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            required
                            :aria-invalid="
                                Boolean(
                                    firstPasswordForm.errors
                                        .password_confirmation,
                                )
                            "
                            :aria-describedby="
                                firstPasswordForm.errors.password_confirmation
                                    ? 'first-password-confirmation-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="first-password-confirmation-error"
                            :message="
                                firstPasswordForm.errors.password_confirmation
                            "
                        />
                    </div>

                    <Button
                        type="submit"
                        :disabled="firstPasswordForm.processing"
                    >
                        Add password
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Connected accounts -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Connected accounts</CardTitle>
                <CardDescription>
                    Sign in with an account you already use. Connecting asks for
                    your password first.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <p
                    v-if="providerError"
                    role="alert"
                    class="rounded-lg border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm break-words text-destructive"
                >
                    {{ providerError }}
                </p>

                <ul
                    v-if="providerRows.length > 0"
                    class="divide-y divide-border"
                >
                    <li
                        v-for="provider in providerRows"
                        :key="provider.key"
                        class="flex flex-col gap-2 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0 space-y-0.5">
                            <p class="text-sm font-medium">
                                {{ provider.label }}
                            </p>
                            <p
                                v-if="provider.account"
                                class="text-xs break-words text-muted-foreground"
                            >
                                {{ provider.account.email }}
                            </p>
                            <p v-else class="text-xs text-muted-foreground">
                                Not connected
                            </p>
                        </div>

                        <div
                            class="flex shrink-0 flex-col items-start gap-1 sm:items-end"
                        >
                            <Button
                                v-if="provider.account"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="openDisconnect(provider.account)"
                            >
                                Disconnect
                            </Button>
                            <template v-else>
                                <Button variant="outline" size="sm" as-child>
                                    <a :href="connectSocial.url(provider.key)">
                                        Connect {{ provider.label }}
                                    </a>
                                </Button>
                                <p class="text-xs text-muted-foreground">
                                    You'll be asked for your password.
                                </p>
                            </template>
                        </div>
                    </li>
                </ul>

                <p v-else class="text-sm text-muted-foreground">
                    No social sign-in options are available.
                </p>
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

        <Dialog v-model:open="disconnectDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Disconnect {{ providerToDisconnect?.label }}?
                    </DialogTitle>
                    <DialogDescription>
                        You will no longer be able to sign in with
                        {{ providerToDisconnect?.label }}.
                        <template
                            v-if="
                                !props.has_password &&
                                props.social_accounts.length <= 1
                            "
                        >
                            Add a password first, or you will be locked out.
                        </template>
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="providerToDisconnect = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        :disabled="disconnecting"
                        @click="disconnect"
                    >
                        Disconnect {{ providerToDisconnect?.label }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
