<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import ComparisonAndPhilosophySection from '@/components/landing/ComparisonAndPhilosophySection.vue';
import FaqSection from '@/components/landing/FaqSection.vue';
import FeaturesSection from '@/components/landing/FeaturesSection.vue';
import FinalCtaSection from '@/components/landing/FinalCtaSection.vue';
import HeroVideoPlayer from '@/components/landing/HeroVideoPlayer.vue';
import HowItWorksSection from '@/components/landing/HowItWorksSection.vue';
import LandingFooter from '@/components/landing/LandingFooter.vue';
import LandingNavbar from '@/components/landing/LandingNavbar.vue';
import PricingSection from '@/components/landing/PricingSection.vue';
import ProblemSection from '@/components/landing/ProblemSection.vue';
import SolutionAndDemoSection from '@/components/landing/SolutionAndDemoSection.vue';
import type { LandingCatalogue } from '@/types';

const props = withDefaults(
    defineProps<{
        catalogue?: LandingCatalogue;
    }>(),
    {
        catalogue: () => ({
            offered: false,
            plans: [],
            common_features: [],
            trial: { days: 7, credits: 250 },
            topup: { price: '$1.00', credits: 75 },
            canonical_url: '/',
            hero_media: {
                has_video: false,
                desktop_mp4: null,
                mobile_mp4: null,
                webm: null,
                vtt: '/media/hero-story.vtt',
                poster: '/media/hero-poster.svg',
            },
        }),
    },
);

const pageTitle = 'Stop Learning English. Start Speaking English.';
const pageDescription =
    'Your personal English speaking partner. Practise real-life conversations, get instant grammar corrections and natural phrasing, build vocabulary, and speak with confidence.';

const ogImageUrl = computed(() => {
    const base = props.catalogue.canonical_url.replace(/\/$/, '');

    return `${base}${props.catalogue.hero_media.poster}`;
});
</script>

<template>
    <div class="min-h-dvh overflow-x-hidden bg-background text-foreground">
        <Head :title="pageTitle">
            <meta
                head-key="description"
                name="description"
                :content="pageDescription"
            />
            <link
                head-key="canonical"
                rel="canonical"
                :href="catalogue.canonical_url"
            />
            <meta head-key="og:type" property="og:type" content="website" />
            <meta
                head-key="og:site_name"
                property="og:site_name"
                content="Spoken English Companion"
            />
            <meta
                head-key="og:title"
                property="og:title"
                :content="pageTitle"
            />
            <meta
                head-key="og:description"
                property="og:description"
                :content="pageDescription"
            />
            <meta
                head-key="og:url"
                property="og:url"
                :content="catalogue.canonical_url"
            />
            <meta
                head-key="og:image"
                property="og:image"
                :content="ogImageUrl"
            />
            <meta
                head-key="twitter:card"
                name="twitter:card"
                content="summary_large_image"
            />
            <meta
                head-key="twitter:title"
                name="twitter:title"
                :content="pageTitle"
            />
            <meta
                head-key="twitter:description"
                name="twitter:description"
                :content="pageDescription"
            />
            <meta
                head-key="twitter:image"
                name="twitter:image"
                :content="ogImageUrl"
            />
        </Head>

        <a
            href="#main-content"
            class="sr-only rounded-md bg-primary px-3 py-2 text-sm font-medium text-primary-foreground outline-none focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:ring-3 focus:ring-ring/50"
        >
            Skip to content
        </a>

        <LandingNavbar />

        <main id="main-content" tabindex="-1" class="outline-none">
            <HeroVideoPlayer :hero-media="catalogue.hero_media" />
            <ProblemSection />
            <SolutionAndDemoSection />
            <FeaturesSection />
            <HowItWorksSection />
            <PricingSection :catalogue="catalogue" />
            <ComparisonAndPhilosophySection />
            <FaqSection />
            <FinalCtaSection />
        </main>

        <LandingFooter />
    </div>
</template>
