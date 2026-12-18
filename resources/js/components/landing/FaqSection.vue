<script setup lang="ts">
import { ref } from 'vue';
import { ChevronDownIcon } from '@lucide/vue';
import { FAQ_ITEMS } from '@/data/landing';

const openId = ref<string | null>(FAQ_ITEMS[0]?.id ?? null);

function toggle(id: string): void {
    openId.value = openId.value === id ? null : id;
}
</script>

<template>
    <section
        id="faq"
        aria-labelledby="faq-heading"
        class="border-b border-border/60 bg-background py-16 sm:py-24"
    >
        <div class="mx-auto max-w-3xl px-4 sm:px-6">
            <div class="text-center">
                <p
                    class="text-xs font-semibold tracking-wider text-primary uppercase sm:text-sm"
                >
                    Questions & Answers
                </p>
                <h2
                    id="faq-heading"
                    class="mt-2 text-2xl font-semibold tracking-tight text-balance sm:text-3xl lg:text-4xl"
                >
                    Frequently Asked Questions
                </h2>
                <p
                    class="mt-3 text-base text-pretty text-muted-foreground sm:text-lg"
                >
                    Clear answers about how practice works, what stays free, and
                    how Premium plans and credits behave.
                </p>
            </div>

            <div
                class="mt-10 divide-y divide-border rounded-2xl border border-border bg-card"
            >
                <div v-for="item in FAQ_ITEMS" :key="item.id">
                    <h3>
                        <button
                            :id="`faq-trigger-${item.id}`"
                            type="button"
                            :aria-expanded="openId === item.id"
                            :aria-controls="`faq-panel-${item.id}`"
                            class="flex min-h-14 w-full items-center justify-between gap-4 px-5 py-4 text-left text-sm font-medium text-foreground transition-colors hover:bg-muted/40 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none sm:px-6 sm:text-base"
                            @click="toggle(item.id)"
                        >
                            <span>{{ item.question }}</span>
                            <ChevronDownIcon
                                :class="[
                                    'size-4 shrink-0 text-muted-foreground transition-transform duration-200',
                                    openId === item.id ? 'rotate-180' : '',
                                ]"
                                aria-hidden="true"
                            />
                        </button>
                    </h3>

                    <div
                        v-show="openId === item.id"
                        :id="`faq-panel-${item.id}`"
                        role="region"
                        :aria-labelledby="`faq-trigger-${item.id}`"
                        class="px-5 pb-5 text-sm leading-relaxed text-muted-foreground sm:px-6"
                    >
                        {{ item.answer }}
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
