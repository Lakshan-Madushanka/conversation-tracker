<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOutIcon, ShieldCheckIcon, UserIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { logout } from '@/routes';
import { account, security } from '@/routes/settings';

/**
 * The learner's own menu: Account, Security and Sign out. The trigger shows
 * the learner's name where there is room and an icon when there is not.
 */
const props = withDefaults(
    defineProps<{
        /** Use an icon-only trigger, for the collapsed sidebar. */
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);

const learnerName = computed(
    () => usePage().props?.auth?.user?.name ?? 'Account',
);

const signingOut = ref(false);

function signOut(): void {
    if (signingOut.value) {
        return;
    }

    signingOut.value = true;

    router.post(
        logout.url(),
        {},
        {
            onFinish: () => {
                signingOut.value = false;
            },
        },
    );
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                v-if="props.compact"
                type="button"
                variant="ghost"
                size="icon-sm"
                aria-label="Account menu"
                title="Account menu"
            >
                <UserIcon aria-hidden="true" />
            </Button>
            <Button
                v-else
                type="button"
                variant="ghost"
                size="sm"
                class="min-w-0 justify-start px-2 text-sm font-normal"
                aria-label="Account menu"
            >
                <span class="truncate" :title="learnerName">
                    {{ learnerName }}
                </span>
            </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent align="end" class="w-56">
            <DropdownMenuItem as-child>
                <Link :href="account.url()">
                    <UserIcon aria-hidden="true" />
                    Account
                </Link>
            </DropdownMenuItem>

            <DropdownMenuItem as-child>
                <Link :href="security.url()">
                    <ShieldCheckIcon aria-hidden="true" />
                    Security
                </Link>
            </DropdownMenuItem>

            <DropdownMenuSeparator />

            <DropdownMenuItem
                variant="destructive"
                :disabled="signingOut"
                @select="signOut"
            >
                <LogOutIcon aria-hidden="true" />
                Sign out
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
