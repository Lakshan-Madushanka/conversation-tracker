<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { login, register } from '@/routes';

const currentYear = new Date().getFullYear();
</script>

<template>
    <footer class="border-t border-border bg-card text-card-foreground">
        <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16">
            <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <AppLogo />
                    <p
                        class="mt-3 max-w-xs text-sm leading-relaxed text-muted-foreground"
                    >
                        Stop Learning English. Start Speaking English. A calm,
                        private companion to practise real conversations, learn
                        from mistakes, and build lasting fluency.
                    </p>
                </div>

                <div
                    class="grid grid-cols-2 gap-8 sm:grid-cols-3 lg:col-span-8"
                >
                    <div>
                        <h3 class="text-sm font-semibold text-foreground">
                            Product
                        </h3>
                        <ul
                            class="mt-3 space-y-2.5 text-sm text-muted-foreground"
                        >
                            <li>
                                <a
                                    href="#features"
                                    class="hover:text-foreground"
                                >
                                    Features
                                </a>
                            </li>
                            <li>
                                <a href="#demo" class="hover:text-foreground">
                                    Interactive Demo
                                </a>
                            </li>
                            <li>
                                <a
                                    href="#how-it-works"
                                    class="hover:text-foreground"
                                >
                                    How It Works
                                </a>
                            </li>
                            <li>
                                <a
                                    href="#pricing"
                                    class="hover:text-foreground"
                                >
                                    Pricing
                                </a>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <h3 class="text-sm font-semibold text-foreground">
                            Account
                        </h3>
                        <ul
                            class="mt-3 space-y-2.5 text-sm text-muted-foreground"
                        >
                            <li>
                                <Link
                                    :href="login.url()"
                                    class="hover:text-foreground"
                                >
                                    Login
                                </Link>
                            </li>
                            <li>
                                <Link
                                    :href="register.url()"
                                    class="hover:text-foreground"
                                >
                                    Register
                                </Link>
                            </li>
                            <li>
                                <a
                                    href="#pricing"
                                    class="hover:text-foreground"
                                >
                                    7-Day Free Trial
                                </a>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <h3 class="text-sm font-semibold text-foreground">
                            Resources & Trust
                        </h3>
                        <ul
                            class="mt-3 space-y-2.5 text-sm text-muted-foreground"
                        >
                            <li>
                                <a href="#faq" class="hover:text-foreground">
                                    FAQ
                                </a>
                            </li>
                            <li>
                                <a href="#why-us" class="hover:text-foreground">
                                    Learning Philosophy
                                </a>
                            </li>
                            <li>
                                <a href="#hero" class="hover:text-foreground">
                                    Back to Top
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div
                class="mt-10 flex flex-col items-start justify-between gap-3 border-t border-border pt-6 text-xs text-muted-foreground sm:flex-row sm:items-center"
            >
                <p>
                    &copy; {{ currentYear }} Spoken English Companion. All
                    rights reserved.
                </p>
                <p>
                    Private to your account · Secure Stripe billing · Free data
                    export anytime
                </p>
            </div>
        </div>
    </footer>
</template>
