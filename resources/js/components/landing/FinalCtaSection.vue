<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRightIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { register } from '@/routes';
</script>

<template>
    <section
        aria-labelledby="final-cta-heading"
        class="relative overflow-hidden bg-slate-950 py-16 text-white sm:py-24"
    >
        <div
            class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,_rgba(99,102,241,0.28),_transparent_55%),radial-gradient(ellipse_at_bottom_left,_rgba(14,165,233,0.18),_transparent_50%)]"
            aria-hidden="true"
        />

        <div class="relative mx-auto max-w-4xl px-4 text-center sm:px-6">
            <h2
                id="final-cta-heading"
                class="text-2xl font-semibold tracking-tight text-balance sm:text-4xl"
            >
                Your Next English Conversation Could Be Different.
            </h2>
            <p
                class="mx-auto mt-4 max-w-2xl text-base leading-relaxed text-pretty text-slate-300 sm:text-lg"
            >
                You don’t need another grammar book. You need a place to
                practise, make mistakes, learn, and improve.
            </p>

            <div
                class="mt-8 flex flex-col justify-center gap-3 sm:flex-row sm:items-center"
            >
                <Button
                    size="lg"
                    class="min-h-11 bg-white text-slate-950 hover:bg-slate-100"
                    as-child
                >
                    <Link :href="register.url()">
                        Start Practising for Free
                        <ArrowRightIcon aria-hidden="true" />
                    </Link>
                </Button>

                <Button
                    variant="outline"
                    size="lg"
                    class="min-h-11 border-white/25 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                    as-child
                >
                    <a href="#features">Explore Features</a>
                </Button>
            </div>
        </div>
    </section>
</template>
