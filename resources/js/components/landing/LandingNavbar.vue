<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRightIcon, MenuIcon, XIcon } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { login, register } from '@/routes';

const navLinks = [
    { label: 'Home', href: '#hero' },
    { label: 'Features', href: '#features' },
    { label: 'How It Works', href: '#how-it-works' },
    { label: 'Pricing', href: '#pricing' },
    { label: 'FAQ', href: '#faq' },
];

const scrolled = ref(false);
const mobileMenuOpen = ref(false);

function handleScroll(): void {
    scrolled.value = window.scrollY > 36;
}

function closeMobileMenu(): void {
    mobileMenuOpen.value = false;
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && mobileMenuOpen.value) {
        mobileMenuOpen.value = false;
    }
}

onMounted(() => {
    handleScroll();
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <header
        :class="[
            'fixed inset-x-0 top-0 z-40 transition-colors duration-200',
            scrolled || mobileMenuOpen
                ? 'border-b border-border/80 bg-background/95 text-foreground shadow-xs backdrop-blur-md'
                : 'border-b border-white/10 bg-slate-950/35 text-white backdrop-blur-xs',
        ]"
    >
        <div
            class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6"
        >
            <a
                href="#hero"
                class="rounded-md focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                aria-label="Spoken English Companion home"
            >
                <AppLogo compact />
            </a>

            <nav
                aria-label="Primary navigation"
                class="hidden items-center gap-6 md:flex"
            >
                <a
                    v-for="item in navLinks"
                    :key="item.href"
                    :href="item.href"
                    :class="[
                        'rounded-sm text-sm font-medium transition-colors focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                        scrolled
                            ? 'text-muted-foreground hover:text-foreground'
                            : 'text-white/85 hover:text-white',
                    ]"
                >
                    {{ item.label }}
                </a>
            </nav>

            <div class="flex items-center gap-2">
                <ThemeToggle
                    :class="
                        scrolled || mobileMenuOpen
                            ? ''
                            : 'text-white hover:bg-white/15 hover:text-white'
                    "
                />

                <div class="hidden items-center gap-2 sm:flex">
                    <Button
                        variant="ghost"
                        size="sm"
                        :class="
                            scrolled
                                ? ''
                                : 'text-white hover:bg-white/15 hover:text-white'
                        "
                        as-child
                    >
                        <Link :href="login.url()">Sign in</Link>
                    </Button>
                    <Button size="sm" as-child>
                        <Link :href="register.url()">
                            Get Started
                            <ArrowRightIcon
                                class="size-3.5"
                                aria-hidden="true"
                            />
                        </Link>
                    </Button>
                </div>

                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :class="[
                        'md:hidden',
                        scrolled || mobileMenuOpen
                            ? ''
                            : 'text-white hover:bg-white/15 hover:text-white',
                    ]"
                    :aria-expanded="mobileMenuOpen"
                    aria-controls="mobile-landing-menu"
                    :aria-label="
                        mobileMenuOpen
                            ? 'Close navigation menu'
                            : 'Open navigation menu'
                    "
                    @click="mobileMenuOpen = !mobileMenuOpen"
                >
                    <XIcon v-if="mobileMenuOpen" aria-hidden="true" />
                    <MenuIcon v-else aria-hidden="true" />
                </Button>
            </div>
        </div>

        <div
            v-if="mobileMenuOpen"
            id="mobile-landing-menu"
            class="border-t border-border bg-background px-4 py-4 text-foreground shadow-lg md:hidden"
        >
            <nav aria-label="Mobile navigation" class="flex flex-col gap-1">
                <a
                    v-for="item in navLinks"
                    :key="item.href"
                    :href="item.href"
                    class="flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-foreground hover:bg-accent"
                    @click="closeMobileMenu"
                >
                    {{ item.label }}
                </a>
            </nav>

            <div
                class="mt-4 grid grid-cols-2 gap-2 border-t border-border pt-4"
            >
                <Button variant="outline" class="min-h-11" as-child>
                    <Link :href="login.url()" @click="closeMobileMenu">
                        Sign in
                    </Link>
                </Button>
                <Button class="min-h-11" as-child>
                    <Link :href="register.url()" @click="closeMobileMenu">
                        Get Started
                    </Link>
                </Button>
            </div>
        </div>
    </header>
</template>
