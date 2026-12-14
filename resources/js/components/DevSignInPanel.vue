<script setup lang="ts">
import { ChevronDownIcon } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { UserRole } from '@/types';

const props = defineProps<{
    loginUrl: string;
    roles: Array<{ value: UserRole; label: string }>;
}>();

function signInAs(role: UserRole): void {
    router.post(props.loginUrl, {
        user_attributes: JSON.stringify({ role }),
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
                Local development only. Picks the first account holding the
                role, or creates one.
            </p>
        </div>

        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    class="h-11 w-full justify-between"
                >
                    Select a role
                    <ChevronDownIcon
                        aria-hidden="true"
                        class="size-4 text-muted-foreground"
                    />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent>
                <DropdownMenuItem
                    v-for="role in roles"
                    :key="role.value"
                    class="cursor-pointer"
                    @select="signInAs(role.value)"
                >
                    Sign in as {{ role.label }}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    </section>
</template>
