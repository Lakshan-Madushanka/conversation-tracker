<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRightIcon, EllipsisIcon } from '@lucide/vue';
import { cn } from 'cn';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    useActiveHref,
    useMobileMoreNavSections,
    mobilePrimaryNav,
    type NavItem,
} from '@/lib/navigation';

const { activeWithin } = useActiveHref();
const moreSections = useMobileMoreNavSections();
const moreItems = computed<NavItem[]>(() =>
    moreSections.value.flatMap((section) => section.items),
);
const activeMoreHref = computed(() =>
    activeWithin(moreItems.value.map((item) => item.href)),
);
const activePrimaryHref = computed(() =>
    activeWithin(mobilePrimaryNav.map((item) => item.href)),
);
const moreIsActive = computed(() => activeMoreHref.value !== '');
const moreOpen = ref(false);

/** Whether this specific link is the current page, within this nav's list. */
const isPrimaryCurrent = (href: string) => activePrimaryHref.value === href;
const isMoreCurrent = (href: string) => activeMoreHref.value === href;

const linkClasses = (active: boolean) =>
    cn(
        'flex h-16 flex-col items-center justify-center gap-1 px-1 text-center text-[0.7rem] font-medium transition-colors outline-none focus-visible:ring-3 focus-visible:ring-ring/50',
        active ? 'text-primary' : 'text-muted-foreground',
    );
</script>

<template>
    <nav
        class="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
        aria-label="Primary"
    >
        <ul class="grid grid-cols-5">
            <li v-for="item in mobilePrimaryNav" :key="item.href">
                <Link
                    :href="item.href"
                    :aria-current="
                        isPrimaryCurrent(item.href) ? 'page' : undefined
                    "
                    :class="linkClasses(isPrimaryCurrent(item.href))"
                >
                    <component
                        :is="item.icon"
                        class="size-5"
                        aria-hidden="true"
                    />
                    <span>{{ item.shortLabel ?? item.label }}</span>
                </Link>
            </li>

            <li>
                <Sheet v-model:open="moreOpen">
                    <SheetTrigger as-child>
                        <button
                            type="button"
                            :class="linkClasses(moreIsActive)"
                            aria-haspopup="dialog"
                        >
                            <EllipsisIcon class="size-5" aria-hidden="true" />
                            <span>More</span>
                        </button>
                    </SheetTrigger>

                    <SheetContent side="bottom" class="rounded-t-2xl">
                        <SheetHeader>
                            <SheetTitle>More</SheetTitle>
                            <SheetDescription>
                                Other places in the app.
                            </SheetDescription>
                        </SheetHeader>

                        <div class="pb-4">
                            <div
                                v-for="(section, index) in moreSections"
                                :key="section.heading ?? index"
                                :class="index > 0 ? 'mt-3' : ''"
                            >
                                <p
                                    v-if="section.heading"
                                    class="px-3 pb-1 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    {{ section.heading }}
                                </p>

                                <ul class="grid gap-1">
                                    <li
                                        v-for="item in section.items"
                                        :key="item.href"
                                    >
                                        <Link
                                            :href="item.href"
                                            :aria-current="
                                                isMoreCurrent(item.href)
                                                    ? 'page'
                                                    : undefined
                                            "
                                            :class="
                                                cn(
                                                    'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors',
                                                    isMoreCurrent(item.href)
                                                        ? 'bg-accent text-primary'
                                                        : 'hover:bg-accent',
                                                )
                                            "
                                            @click="moreOpen = false"
                                        >
                                            <component
                                                :is="item.icon"
                                                class="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span class="flex-1">{{
                                                item.label
                                            }}</span>
                                            <ChevronRightIcon
                                                class="size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </SheetContent>
                </Sheet>
            </li>
        </ul>
    </nav>
</template>
