import { mount } from '@vue/test-utils';
import { beforeAll, describe, expect, it, vi } from 'vite-plus/test';
import Welcome from '@/pages/Welcome.vue';
import { login, register } from '@/routes';
import type { LandingCatalogue } from '@/types';

function makeCatalogue(
    overrides: Partial<LandingCatalogue> = {},
): LandingCatalogue {
    return {
        offered: true,
        plans: [
            {
                value: 'starter',
                name: 'Starter',
                label: 'Getting started',
                description: 'Good for a few guided conversations each month.',
                price: '$5.00',
                price_cents: 500,
                credits: 500,
                credit_value: '0.01',
                configured: true,
                features: ['500 practice credits each month'],
            },
            {
                value: 'plus',
                name: 'Plus',
                label: 'Regular practice',
                description: 'Room for regular conversations and topic ideas.',
                price: '$12.00',
                price_cents: 1200,
                credits: 1500,
                credit_value: '0.008',
                configured: true,
                features: ['1,500 practice credits each month'],
            },
        ],
        common_features: [
            'Everything in Free: sessions, notebooks, Collections, and your data export',
            'Smart review & exercises for the words and mistakes you collect',
        ],
        trial: { days: 7, credits: 250 },
        topup: { price: '$1.00', credits: 75 },
        canonical_url: 'http://localhost',
        hero_media: {
            has_video: false,
            desktop_mp4: null,
            mobile_mp4: null,
            webm: null,
            vtt: '/media/hero-story.vtt',
            poster: '/media/hero-poster.svg',
        },
        ...overrides,
    };
}

beforeAll(() => {
    Object.defineProperty(window, 'matchMedia', {
        writable: true,
        value: vi.fn().mockImplementation((query: string) => ({
            matches: false,
            media: query,
            onchange: null,
            addListener: vi.fn(),
            removeListener: vi.fn(),
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
            dispatchEvent: vi.fn(),
        })),
    });
});

describe('Welcome landing page', () => {
    it('communicates the core message and links CTAs to login and register routes', () => {
        const wrapper = mount(Welcome, {
            props: { catalogue: makeCatalogue() },
        });

        expect(wrapper.text()).toContain(
            'Stop Learning English. Start Speaking English.',
        );

        const hrefs = wrapper
            .findAll('a')
            .map((anchor) => anchor.attributes('href'));

        expect(hrefs).toContain(register.url());
        expect(hrefs).toContain(login.url());
    });

    it('plays, scrubs, stops, restarts, and toggles captions in the embedded 3D film player', async () => {
        const wrapper = mount(Welcome, {
            props: { catalogue: makeCatalogue() },
        });

        // Before playback starts, caption overlay is hidden
        expect(wrapper.find('[data-hero-caption]').exists()).toBe(false);

        // Scrub into Scene 1 (1s) -> synchronized caption appears
        const scrubber = wrapper.find(
            'input[aria-label="Film timeline scrubber"]',
        );
        await scrubber.setValue('1');
        expect(wrapper.find('[data-hero-caption]').exists()).toBe(true);
        expect(wrapper.find('[data-hero-caption]').text()).toContain(
            'Arjun studied grammar',
        );

        // Toggle captions off and back on
        await wrapper.find('[data-hero-captions]').trigger('click');
        expect(wrapper.find('[data-hero-caption]').exists()).toBe(false);

        await wrapper.find('[data-hero-captions]').trigger('click');
        expect(wrapper.find('[data-hero-caption]').exists()).toBe(true);

        // Stop resets cleanly back to 0:00 and hides captions
        await wrapper.find('[data-hero-stop]').trigger('click');
        expect(wrapper.find('[data-hero-caption]').exists()).toBe(false);

        // Restart starts playback from the opening
        await wrapper.find('[data-hero-restart]').trigger('click');
        expect(wrapper.find('[data-hero-play]').attributes('aria-label')).toBe(
            'Pause film',
        );
    });

    it('switches interactive product demo tabs', async () => {
        const wrapper = mount(Welcome, {
            props: { catalogue: makeCatalogue() },
        });

        const tabs = wrapper.findAll('[role="tab"]');
        expect(tabs.length).toBe(4);

        await tabs[1].trigger('click');
        expect(wrapper.text()).toContain('What I said');
        expect(wrapper.text()).toContain('More natural version');

        await tabs[2].trigger('click');
        expect(wrapper.text()).toContain('Collections · Combined Study Index');

        await tabs[3].trigger('click');
        expect(wrapper.text()).toContain('Daily Review · Flashcard 1 of 8');
    });

    it('displays active plans from the catalogue and handles paused Premium honestly', () => {
        const offeredWrapper = mount(Welcome, {
            props: { catalogue: makeCatalogue() },
        });

        expect(offeredWrapper.text()).toContain('$0.00');
        expect(offeredWrapper.text()).toContain('$5.00');
        expect(offeredWrapper.text()).toContain('$12.00');
        expect(offeredWrapper.text()).toContain('Try Premium free for 7 days');

        const pausedWrapper = mount(Welcome, {
            props: {
                catalogue: makeCatalogue({ offered: false, plans: [] }),
            },
        });

        expect(pausedWrapper.text()).toContain('Currently Paused');
        expect(pausedWrapper.text()).not.toContain('$5.00');
    });

    it('toggles FAQ accordion items accessibly', async () => {
        const wrapper = mount(Welcome, {
            props: { catalogue: makeCatalogue() },
        });

        const secondTrigger = wrapper.find('#faq-trigger-english-level');
        expect(secondTrigger.attributes('aria-expanded')).toBe('false');

        await secondTrigger.trigger('click');
        expect(secondTrigger.attributes('aria-expanded')).toBe('true');
    });
});
