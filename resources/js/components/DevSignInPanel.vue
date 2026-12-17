<script setup lang="ts">
import { computed } from 'vue';
import { ChevronDownIcon } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { DevLoginAccount } from '@/types';

const props = defineProps<{
    loginUrl: string;
    accounts: DevLoginAccount[];
    defaultAccountId: number | null;
}>();

const defaultAccount = computed(
    () =>
        props.accounts.find(
            (account) => account.id === props.defaultAccountId,
        ) ?? props.accounts[0],
);

function signInAs(account: DevLoginAccount): void {
    router.post(props.loginUrl, {
        key: String(account.id),
        user_attributes: JSON.stringify({ role: account.role }),
    });
}
</script>

<template>
    <section
        aria-labelledby="dev-sign-in-heading"
        class="mt-6 space-y-3 rounded-lg border border-dashed p-4"
    >
        <div class="space-y-1">
            <h2 id="dev-sign-in-heading" class="text-sm font-medium">
                Developer sign in
            </h2>
            <p class="text-xs text-muted-foreground">
                Local development only. Choose a specific developer account.
            </p>
        </div>

        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    class="h-auto min-h-11 w-full justify-between py-2"
                    :disabled="!defaultAccount"
                >
                    <span
                        v-if="defaultAccount"
                        class="min-w-0 flex-1 text-left"
                    >
                        <span class="block truncate">
                            Sign in as {{ defaultAccount.name }}
                        </span>
                        <span
                            class="block truncate text-xs text-muted-foreground"
                        >
                            {{ defaultAccount.email }} ·
                            {{ defaultAccount.role_label }}
                        </span>
                    </span>
                    <span v-else>Select an account</span>
                    <ChevronDownIcon
                        aria-hidden="true"
                        class="size-4 text-muted-foreground"
                    />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                class="max-h-80 max-w-[calc(100vw-2rem)] overflow-y-auto"
            >
                <DropdownMenuItem
                    v-for="account in accounts"
                    :key="account.id"
                    class="cursor-pointer"
                    @select="signInAs(account)"
                >
                    <span class="min-w-0">
                        <span class="block truncate">
                            {{ account.name }}
                        </span>
                        <span
                            class="block truncate text-xs text-muted-foreground"
                        >
                            {{ account.email }} · {{ account.role_label }}
                        </span>
                    </span>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </section>
</template>
