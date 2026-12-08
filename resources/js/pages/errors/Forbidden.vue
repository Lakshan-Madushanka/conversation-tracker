<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ShieldBanIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { home } from '@/routes';
import { exportMethod as settingsExport } from '@/routes/settings';

defineOptions({ layout: AppLayout });
</script>

<template>
    <div class="flex flex-col items-center py-16 text-center">
        <Head title="Not available for your account" />

        <ShieldBanIcon
            class="mb-4 size-12 text-muted-foreground"
            aria-hidden="true"
        />

        <h1 class="text-2xl font-semibold tracking-tight">
            This area is for administrators
        </h1>

        <p class="mt-2 max-w-md text-sm text-muted-foreground">
            Your own data is still here. You can export it from Settings
            whenever you like.
        </p>

        <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
            <Button as-child>
                <Link :href="settingsExport.url()">Export your data</Link>
            </Button>

            <Button variant="outline" as-child>
                <Link :href="home.url()">Go to Home</Link>
            </Button>
        </div>
    </div>
</template>
