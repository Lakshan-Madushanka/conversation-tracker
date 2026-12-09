<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { DownloadIcon, TriangleAlertIcon } from '@lucide/vue';
import AuthFieldError from '@/components/AuthFieldError.vue';
import ThrottleCountdown from '@/components/ThrottleCountdown.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { useThrottleCountdown } from '@/lib/throttle';
import { exportMethod as exportRoute } from '@/routes/settings';
import {
    destroy as destroyAccount,
    email as emailChange,
    profile as nameChange,
} from '@/routes/settings/account';
import type { AccountDeletionRules, AccountProfile } from '@/types';

defineOptions({ layout: [AppLayout, SettingsLayout] });

const props = defineProps<{
    account: AccountProfile;
    deletion: AccountDeletionRules;
    status?: string | null;
}>();

const page = usePage();

const nameForm = useForm({ name: props.account.name });

const emailForm = useForm({ email: '', password: '' });

const deleteForm = useForm({ password: '', confirm: '' });

const deleteOpen = ref(false);

const {
    active: throttleActive,
    label: throttleLabel,
    appliesTo,
} = useThrottleCountdown();

/** The email form is the one this page can be throttled on. */
const emailThrottled = computed(() => appliesTo('email'));

/** A refused confirmation link lands here; the form's own errors stay beside the field. */
const emailError = computed(
    () => emailForm.errors.email ?? page.props.errors.email ?? '',
);

function saveName(): void {
    nameForm.patch(nameChange.url(), { preserveScroll: true });
}

function saveEmail(): void {
    emailForm.patch(emailChange.url(), {
        preserveScroll: true,
        onSuccess: () => emailForm.reset(),
    });
}

function deleteAccount(): void {
    deleteForm.delete(destroyAccount.url(), { preserveScroll: true });
}
</script>

<template>
    <div class="min-w-0 space-y-4">
        <Head title="Account" />

        <p
            v-if="props.status"
            role="status"
            class="rounded-lg bg-muted px-3 py-2 text-sm break-words"
        >
            {{ props.status }}
        </p>

        <!-- Profile -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Your name</CardTitle>
                <CardDescription>
                    The name shown in the app. Changing it sends no email.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-3" @submit.prevent="saveName">
                    <div class="space-y-1.5">
                        <Label for="account-name">Name</Label>
                        <Input
                            id="account-name"
                            v-model="nameForm.name"
                            type="text"
                            autocomplete="name"
                            required
                            :aria-invalid="Boolean(nameForm.errors.name)"
                            :aria-describedby="
                                nameForm.errors.name
                                    ? 'account-name-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="account-name-error"
                            :message="nameForm.errors.name"
                        />
                    </div>

                    <Button type="submit" :disabled="nameForm.processing">
                        Save name
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Email -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Email address</CardTitle>
                <CardDescription class="break-words">
                    Your sign-in address is
                    <span class="font-medium text-foreground">{{
                        props.account.email
                    }}</span
                    >.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <p
                    v-if="props.account.pending_email"
                    role="status"
                    class="rounded-lg border border-dashed px-3 py-2 text-sm break-words"
                >
                    Waiting for
                    <span class="font-medium text-foreground">{{
                        props.account.pending_email
                    }}</span>
                    to confirm. Your sign-in address stays
                    <span class="font-medium text-foreground">{{
                        props.account.email
                    }}</span
                    >.
                </p>

                <Alert v-if="emailError" variant="destructive">
                    <TriangleAlertIcon aria-hidden="true" />
                    <AlertTitle>We could not change your email</AlertTitle>
                    <AlertDescription>
                        <p class="break-words">{{ emailError }}</p>
                    </AlertDescription>
                </Alert>

                <form class="space-y-3" @submit.prevent="saveEmail">
                    <div class="space-y-1.5">
                        <Label for="account-email">New email address</Label>
                        <Input
                            id="account-email"
                            v-model="emailForm.email"
                            type="email"
                            autocomplete="email"
                            required
                            :aria-invalid="Boolean(emailError)"
                        />
                        <p class="text-xs text-muted-foreground">
                            The new address must confirm a link before it
                            becomes your sign-in address. We will notify your
                            current address.
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="account-email-password">
                            Current password
                        </Label>
                        <Input
                            id="account-email-password"
                            v-model="emailForm.password"
                            type="password"
                            autocomplete="current-password"
                            required
                            :aria-invalid="Boolean(emailForm.errors.password)"
                            :aria-describedby="
                                emailForm.errors.password
                                    ? 'account-email-password-error'
                                    : undefined
                            "
                        />
                        <AuthFieldError
                            id="account-email-password-error"
                            :message="emailForm.errors.password"
                        />
                    </div>

                    <ThrottleCountdown
                        :active="throttleActive"
                        :label="throttleLabel"
                    />

                    <Button
                        type="submit"
                        :disabled="emailForm.processing || emailThrottled"
                    >
                        Send confirmation link
                    </Button>
                </form>
            </CardContent>
        </Card>

        <!-- Danger zone -->
        <Card class="border-destructive/40">
            <CardHeader>
                <CardTitle class="text-base text-destructive">
                    Delete account
                </CardTitle>
                <CardDescription class="space-y-2">
                    <span class="block">
                        Deleting locks your account at once and signs out every
                        device. You have {{ props.deletion.grace_days }} days to
                        restore it by signing in with your password. After that
                        it is permanently deleted: your sessions, notebooks,
                        review history and settings are removed, and the email
                        can be registered again.
                    </span>
                    <span class="block">
                        Stored admin database backups are point-in-time copies
                        and are not scrubbed retroactively.
                    </span>
                </CardDescription>
            </CardHeader>
            <CardContent>
                <AlertDialog v-model:open="deleteOpen">
                    <AlertDialogTrigger as-child>
                        <Button type="button" variant="destructive">
                            Delete account
                        </Button>
                    </AlertDialogTrigger>

                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Delete your account?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                Your account is locked immediately. Signing in
                                with your password restores it for
                                {{ props.deletion.grace_days }} days; after that
                                it is permanently removed.
                            </AlertDialogDescription>
                        </AlertDialogHeader>

                        <Link
                            :href="exportRoute.url()"
                            class="inline-flex items-center gap-2 rounded-lg text-sm font-medium text-primary hover:underline focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                        >
                            <DownloadIcon class="size-4" aria-hidden="true" />
                            Download a final copy of your data
                        </Link>

                        <form class="space-y-3" @submit.prevent="deleteAccount">
                            <div class="space-y-1.5">
                                <Label for="delete-password">
                                    Current password
                                </Label>
                                <Input
                                    id="delete-password"
                                    v-model="deleteForm.password"
                                    type="password"
                                    autocomplete="current-password"
                                    required
                                    :aria-invalid="
                                        Boolean(deleteForm.errors.password)
                                    "
                                    :aria-describedby="
                                        deleteForm.errors.password
                                            ? 'delete-password-error'
                                            : undefined
                                    "
                                />
                                <AuthFieldError
                                    id="delete-password-error"
                                    :message="deleteForm.errors.password"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="delete-confirm">
                                    Type
                                    {{ props.deletion.confirmation_word }} to
                                    confirm
                                </Label>
                                <Input
                                    id="delete-confirm"
                                    v-model="deleteForm.confirm"
                                    type="text"
                                    autocomplete="off"
                                    autocapitalize="characters"
                                    spellcheck="false"
                                    required
                                    :aria-invalid="
                                        Boolean(deleteForm.errors.confirm)
                                    "
                                    :aria-describedby="
                                        deleteForm.errors.confirm
                                            ? 'delete-confirm-error'
                                            : undefined
                                    "
                                />
                                <AuthFieldError
                                    id="delete-confirm-error"
                                    :message="deleteForm.errors.confirm"
                                />
                            </div>

                            <AlertDialogFooter>
                                <AlertDialogCancel>Cancel</AlertDialogCancel>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    :disabled="deleteForm.processing"
                                >
                                    {{
                                        deleteForm.processing
                                            ? 'Locking account…'
                                            : 'Delete account'
                                    }}
                                </Button>
                            </AlertDialogFooter>
                        </form>
                    </AlertDialogContent>
                </AlertDialog>
            </CardContent>
        </Card>
    </div>
</template>
