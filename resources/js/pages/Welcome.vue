<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRightIcon,
    BookOpenTextIcon,
    CheckIcon,
    MicIcon,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { login, register } from '@/routes';

const points = [
    {
        icon: MicIcon,
        text: 'Practise a conversation and capture it while it’s fresh.',
    },
    {
        icon: BookOpenTextIcon,
        text: 'Keep vocabulary, phrases and grammar notes in one place.',
    },
    {
        icon: CheckIcon,
        text: 'Review what you struggled with until it sticks.',
    },
];
</script>

<template>
    <Head title="Welcome" />

    <div class="flex min-h-dvh flex-col bg-background">
        <a
            href="#welcome-content"
            class="sr-only rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground outline-none focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:ring-3 focus:ring-ring/50"
        >
            Skip to content
        </a>

        <header
            class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6"
        >
            <AppLogo />
            <ThemeToggle />
        </header>

        <main
            id="welcome-content"
            tabindex="-1"
            class="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center px-4 py-10 outline-none sm:px-6 lg:py-16"
        >
            <p class="text-sm font-medium text-primary">
                Spoken English Companion
            </p>
            <h1
                class="mt-3 text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
            >
                Turn every conversation into practice you keep.
            </h1>
            <p
                class="mt-4 max-w-prose text-base text-pretty text-muted-foreground"
            >
                Log what you said, note the words you reached for, and review
                them a little each day — so the next conversation comes easier.
            </p>

            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <Button size="lg" class="h-11 sm:w-auto" as-child>
                    <Link :href="register.url()">
                        Create an account
                        <ArrowRightIcon aria-hidden="true" />
                    </Link>
                </Button>
                <Button
                    variant="outline"
                    size="lg"
                    class="h-11 sm:w-auto"
                    as-child
                >
                    <Link :href="login.url()">Sign in</Link>
                </Button>
            </div>

            <ul class="mt-10 grid gap-4 sm:mt-14 sm:grid-cols-3">
                <li
                    v-for="point in points"
                    :key="point.text"
                    class="flex items-start gap-3"
                >
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"
                        aria-hidden="true"
                    >
                        <component :is="point.icon" class="size-4" />
                    </span>
                    <span class="text-sm text-muted-foreground">
                        {{ point.text }}
                    </span>
                </li>
            </ul>
        </main>

        <footer class="px-4 py-5 text-center text-xs text-muted-foreground">
            Your practice stays private to your account.
        </footer>
    </div>
</template>
