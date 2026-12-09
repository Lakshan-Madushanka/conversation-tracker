<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { redirect as socialRedirect } from '@/routes/social';

const providers = computed(() =>
    usePage().props.social.providers.filter((provider) => provider.available),
);
</script>

<template>
    <div v-if="providers.length > 0" class="space-y-4">
        <div class="flex items-center gap-3" aria-hidden="true">
            <span class="h-px flex-1 bg-border" />
            <span
                class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
            >
                or
            </span>
            <span class="h-px flex-1 bg-border" />
        </div>

        <Button
            v-for="provider in providers"
            :key="provider.key"
            variant="outline"
            size="lg"
            class="h-11 w-full"
            as-child
        >
            <a :href="socialRedirect.url(provider.key)">
                Continue with {{ provider.label }}
            </a>
        </Button>
    </div>
</template>
