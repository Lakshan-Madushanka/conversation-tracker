<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { LaptopIcon, LogOutIcon } from '@lucide/vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import RecoveryCodesDialog from '@/components/RecoveryCodesDialog.vue';
import ThrottleCountdown from '@/components/ThrottleCountdown.vue';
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
import { useMergedFormErrors, useThrottleCountdown } from '@/lib/throttle';
import { password as passwordRoute } from '@/routes/settings/security';
import { set as setPasswordRoute } from '@/routes/settings/security/password';
import {
    destroy as destroyTwoFactor,
    recoveryCodes as regenerateRecoveryCodesRoute,
    setup as setupTwoFactorRoute,
} from '@/routes/settings/security/two-factor';
import {
    connect as connectSocial,
    disconnect as disconnectSocial,
} from '@/routes/settings/security/social';
import {
    destroy as destroySession,
    destroyOthers as destroyOtherSessions,
} from '@/routes/settings/security/sessions';
import type {
    ActiveSession,
    ConnectedSocialAccount,
    TwoFactorStatus,
} from '@/types';

defineOptions({ layout: [AppLayout, SettingsLayout] });

const props = defineProps<{
    has_password: boolean;
    two_factor: TwoFactorStatus;
    recovery_codes?: string[] | null;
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

const disableTwoFactorForm = useForm({
    current_password: '',
    code: '',
    recovery_code: '',
});

const regenerateCodesForm = useForm({
    current_password: '',
    code: '',
    recovery_code: '',
});

const {
    active: throttleActive,
    label: throttleLabel,
    appliesTo,
} = useThrottleCountdown();

const passwordErrors = useMergedFormErrors(passwordForm);
const firstPasswordErrors = useMergedFormErrors(firstPasswordForm);
const disableTwoFactorErrors = useMergedFormErrors(disableTwoFactorForm);
const regenerateCodesErrors = useMergedFormErrors(regenerateCodesForm);

/** The password budget covers both shapes of the password card. */
const passwordThrottled = computed(
    () => appliesTo('current_password') || appliesTo('password'),
);

/** Either code field can be the one a two-factor write was throttled on. */
const twoFactorThrottled = computed(
    () => appliesTo('code') || appliesTo('recovery_code'),
);

const disableTwoFactorOpen = ref(false);

const regenerateCodesOpen = ref(false);

const recoveryCodesLabel = computed(() => {
    const count = props.two_factor.recovery_codes_remaining;

    return count === 1
        ? '1 recovery code left.'
        : `${count} recovery codes left.`;
});

const recoveryCodes = computed(() => props.recovery_codes ?? []);

const recoveryCodesOpen = ref(recoveryCodes.value.length > 0);

// A regenerated set arrives without a remount, so it has to open its own dialog.
watch(recoveryCodes, (codes: string[]) => {
    if (codes.length > 0) {
        recoveryCodesOpen.value = true;
    }
});

const twoFactorStatusLabel = computed(() => {
    if (props.two_factor.enabled) {
        return 'On';
    }

    return props.two_factor.pending ? 'Setup in progress' : 'Off';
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

function disableTwoFactor(): void {
    disableTwoFactorForm.delete(destroyTwoFactor.url(), {
        preserveScroll: true,
        onSuccess: () => {
            disableTwoFactorOpen.value = false;
            disableTwoFactorForm.reset();
        },
    });
}

function regenerateCodes(): void {
    regenerateCodesForm.post(regenerateRecoveryCodesRoute.url(), {
        preserveScroll: true,
        onSuccess: () => {
            regenerateCodesOpen.value = false;
            regenerateCodesForm.reset();
        },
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

        <ThrottleCountdown :active="throttleActive" :label="throttleLabel" />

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
                                Boolean(passwordErrors.current_password)
                            "
                            :aria-describedby="
                                passwordErrors.current_password
                                    ? 'current-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="current-password-error"
                            :message="passwordErrors.current_password"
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
                            :aria-invalid="Boolean(passwordErrors.password)"
                            :aria-describedby="
                                passwordErrors.password
                                    ? 'new-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="new-password-error"
                            :message="passwordErrors.password"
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
                                Boolean(passwordErrors.password_confirmation)
                            "
                            :aria-describedby="
                                passwordErrors.password_confirmation
                                    ? 'confirm-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="confirm-password-error"
                            :message="passwordErrors.password_confirmation"
                        />
                    </div>

                    <Button
                        type="submit"
                        :disabled="passwordForm.processing || passwordThrottled"
                    >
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
                                Boolean(firstPasswordErrors.password)
                            "
                            :aria-describedby="
                                firstPasswordErrors.password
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
                            :message="firstPasswordErrors.password"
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
                                    firstPasswordErrors.password_confirmation,
                                )
                            "
                            :aria-describedby="
                                firstPasswordErrors.password_confirmation
                                    ? 'first-password-confirmation-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="first-password-confirmation-error"
                            :message="firstPasswordErrors.password_confirmation"
                        />
                    </div>

                    <Button
                        type="submit"
                        :disabled="
                            firstPasswordForm.processing || passwordThrottled
                        "
                    >
                        Add password
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Two-factor authentication -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">
                    Two-factor authentication
                </CardTitle>
                <CardDescription>
                    Add a second step to sign-in so a stolen password alone
                    cannot open your account.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <RecoveryCodesDialog
                    v-model:open="recoveryCodesOpen"
                    :codes="recoveryCodes"
                />

                <div
                    v-if="recoveryCodes.length > 0 && !recoveryCodesOpen"
                    class="flex flex-col gap-2 rounded-lg border border-primary/30 bg-primary/5 p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-sm text-muted-foreground">
                        Your new recovery codes are on this page only. Once you
                        leave, they are gone for good.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="shrink-0"
                        @click="recoveryCodesOpen = true"
                    >
                        Show recovery codes
                    </Button>
                </div>

                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0 space-y-1">
                        <p
                            class="flex flex-wrap items-center gap-2 text-sm font-medium"
                        >
                            Status
                            <Badge variant="secondary">
                                {{ twoFactorStatusLabel }}
                            </Badge>
                        </p>
                        <p
                            v-if="props.two_factor.enabled"
                            class="text-xs text-muted-foreground"
                        >
                            {{ recoveryCodesLabel }}
                        </p>
                        <p
                            v-else-if="props.two_factor.pending"
                            class="text-xs text-muted-foreground"
                        >
                            Finish setup by confirming a code from your
                            authenticator app.
                        </p>
                        <p v-else class="text-xs text-muted-foreground">
                            Your password is the only step when you sign in.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <template v-if="props.two_factor.enabled">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="regenerateCodesOpen = true"
                            >
                                Regenerate recovery codes
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="disableTwoFactorOpen = true"
                            >
                                Turn off
                            </Button>
                        </template>
                        <Button v-else variant="outline" size="sm" as-child>
                            <Link :href="setupTwoFactorRoute.url()">
                                {{
                                    props.two_factor.pending
                                        ? 'Continue setup'
                                        : 'Set up two-factor'
                                }}
                            </Link>
                        </Button>
                    </div>
                </div>

                <Dialog v-model:open="disableTwoFactorOpen">
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Turn off two-factor authentication?
                            </DialogTitle>
                            <DialogDescription>
                                Your password alone will sign you in again, and
                                your recovery codes will stop working.
                            </DialogDescription>
                        </DialogHeader>

                        <form
                            class="space-y-3"
                            @submit.prevent="disableTwoFactor"
                        >
                            <div v-if="props.has_password" class="space-y-1.5">
                                <Label for="disable-password">
                                    Current password
                                </Label>
                                <Input
                                    id="disable-password"
                                    v-model="
                                        disableTwoFactorForm.current_password
                                    "
                                    type="password"
                                    autocomplete="current-password"
                                    required
                                    :aria-invalid="
                                        Boolean(
                                            disableTwoFactorErrors.current_password,
                                        )
                                    "
                                    :aria-describedby="
                                        disableTwoFactorErrors.current_password
                                            ? 'disable-password-error'
                                            : undefined
                                    "
                                />
                                <AuthFieldError
                                    id="disable-password-error"
                                    :message="
                                        disableTwoFactorErrors.current_password
                                    "
                                />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="disable-code">
                                    Authenticator code
                                </Label>
                                <Input
                                    id="disable-code"
                                    v-model="disableTwoFactorForm.code"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="one-time-code"
                                    autocapitalize="off"
                                    spellcheck="false"
                                    maxlength="6"
                                    :aria-invalid="
                                        Boolean(disableTwoFactorErrors.code)
                                    "
                                    :aria-describedby="
                                        disableTwoFactorErrors.code
                                            ? 'disable-code-error'
                                            : 'disable-code-hint'
                                    "
                                />
                                <p
                                    id="disable-code-hint"
                                    class="text-xs text-muted-foreground"
                                >
                                    Enter a code from your app, or use a
                                    recovery code below.
                                </p>
                                <AuthFieldError
                                    id="disable-code-error"
                                    :message="disableTwoFactorErrors.code"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="disable-recovery-code">
                                    Recovery code
                                </Label>
                                <Input
                                    id="disable-recovery-code"
                                    v-model="disableTwoFactorForm.recovery_code"
                                    type="text"
                                    autocomplete="off"
                                    autocapitalize="characters"
                                    spellcheck="false"
                                    :aria-invalid="
                                        Boolean(
                                            disableTwoFactorErrors.recovery_code,
                                        )
                                    "
                                    :aria-describedby="
                                        disableTwoFactorErrors.recovery_code
                                            ? 'disable-recovery-code-error'
                                            : undefined
                                    "
                                />
                                <AuthFieldError
                                    id="disable-recovery-code-error"
                                    :message="
                                        disableTwoFactorErrors.recovery_code
                                    "
                                />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="disableTwoFactorOpen = false"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    :disabled="
                                        disableTwoFactorForm.processing ||
                                        twoFactorThrottled
                                    "
                                >
                                    Turn off two-factor
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                <Dialog v-model:open="regenerateCodesOpen">
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Replace your recovery codes?
                            </DialogTitle>
                            <DialogDescription>
                                Your current codes stop working immediately. The
                                new set is shown once after you confirm.
                            </DialogDescription>
                        </DialogHeader>

                        <form
                            class="space-y-3"
                            @submit.prevent="regenerateCodes"
                        >
                            <div v-if="props.has_password" class="space-y-1.5">
                                <Label for="regenerate-password">
                                    Current password
                                </Label>
                                <Input
                                    id="regenerate-password"
                                    v-model="
                                        regenerateCodesForm.current_password
                                    "
                                    type="password"
                                    autocomplete="current-password"
                                    required
                                    :aria-invalid="
                                        Boolean(
                                            regenerateCodesErrors.current_password,
                                        )
                                    "
                                    :aria-describedby="
                                        regenerateCodesErrors.current_password
                                            ? 'regenerate-password-error'
                                            : undefined
                                    "
                                />
                                <AuthFieldError
                                    id="regenerate-password-error"
                                    :message="
                                        regenerateCodesErrors.current_password
                                    "
                                />
                            </div>

                            <template v-else>
                                <div class="space-y-1.5">
                                    <Label for="regenerate-code">
                                        Authenticator code
                                    </Label>
                                    <Input
                                        id="regenerate-code"
                                        v-model="regenerateCodesForm.code"
                                        type="text"
                                        inputmode="numeric"
                                        autocomplete="one-time-code"
                                        autocapitalize="off"
                                        spellcheck="false"
                                        maxlength="6"
                                        :aria-invalid="
                                            Boolean(regenerateCodesErrors.code)
                                        "
                                        :aria-describedby="
                                            regenerateCodesErrors.code
                                                ? 'regenerate-code-error'
                                                : 'regenerate-code-hint'
                                        "
                                    />
                                    <p
                                        id="regenerate-code-hint"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Confirm with a code from your app, or
                                        use a recovery code below.
                                    </p>
                                    <AuthFieldError
                                        id="regenerate-code-error"
                                        :message="regenerateCodesErrors.code"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="regenerate-recovery-code">
                                        Recovery code
                                    </Label>
                                    <Input
                                        id="regenerate-recovery-code"
                                        v-model="
                                            regenerateCodesForm.recovery_code
                                        "
                                        type="text"
                                        autocomplete="off"
                                        autocapitalize="characters"
                                        spellcheck="false"
                                        :aria-invalid="
                                            Boolean(
                                                regenerateCodesErrors.recovery_code,
                                            )
                                        "
                                        :aria-describedby="
                                            regenerateCodesErrors.recovery_code
                                                ? 'regenerate-recovery-code-error'
                                                : undefined
                                        "
                                    />
                                    <AuthFieldError
                                        id="regenerate-recovery-code-error"
                                        :message="
                                            regenerateCodesErrors.recovery_code
                                        "
                                    />
                                </div>
                            </template>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="regenerateCodesOpen = false"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    :disabled="
                                        regenerateCodesForm.processing ||
                                        twoFactorThrottled
                                    "
                                >
                                    Replace codes
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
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
                            <template v-else-if="provider.available">
                                <Button variant="outline" size="sm" as-child>
                                    <a :href="connectSocial.url(provider.key)">
                                        Connect {{ provider.label }}
                                    </a>
                                </Button>
                                <p class="text-xs text-muted-foreground">
                                    You'll be asked for your password.
                                </p>
                            </template>
                            <p v-else class="text-xs text-muted-foreground">
                                Not available right now.
                            </p>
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
