<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Card } from '@/components/ui/card';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <div class="flex min-h-dvh flex-col bg-muted/30">
        <a
            href="#auth-content"
            class="sr-only rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground outline-none focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:ring-3 focus:ring-ring/50"
        >
            Skip to content
        </a>

        <header
            class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6"
        >
            <AppLogo compact />
            <ThemeToggle />
        </header>

        <main
            id="auth-content"
            tabindex="-1"
            class="flex flex-1 items-start justify-center px-4 py-6 outline-none sm:items-center sm:py-10"
        >
            <div class="w-full max-w-md">
                <Card class="p-6 sm:p-8">
                    <slot />
                </Card>

                <p class="mt-4 px-2 text-center text-xs text-muted-foreground">
                    Your practice stays private to your account.
                </p>
            </div>
        </main>

        <Toaster position="top-center" />
    </div>
</template>
