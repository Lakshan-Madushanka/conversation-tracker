import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import DailyActivityCard from '@/components/home/DailyActivityCard.vue';
import Home from '@/pages/Home.vue';
import { index as sessionsIndex } from '@/routes/sessions';
import type { DailyActivity, ProgressNumbers, SessionCardData } from '@/types';

function session(id: number): SessionCardData {
    return {
        id,
        topic: `Topic ${id}`,
        session_date: '2026-10-12T09:00:00.000000Z',
        last_edited_at: null,
        archived_at: null,
        status: 'finished',
        counts: {
            questions: 1,
            words: 1,
            phrases: 1,
            mistakes: 1,
            grammar_notes: 1,
        },
    };
}

function zeroProgress(): ProgressNumbers {
    return {
        words: 0,
        phrases: 0,
        mistakes: 0,
        grammar_notes: 0,
        practice_days: 0,
        current_streak: 0,
        longest_streak: 0,
        sessions: 0,
    };
}

function dailyActivity(): DailyActivity {
    return {
        month: {
            key: '2026-11',
            label: 'November 2026',
            year: 2026,
            month: 11,
            is_current: true,
        },
        current_month: '2026-11',
        previous_month: '2026-10',
        next_month: null,
        days: [
            {
                key: '2026-11-01',
                day: 1,
                weekday: 'Sun',
                label: 'Sun 1 Nov',
                conversations_completed: 1,
                reviews_finished: 0,
            },
        ],
        totals: { conversations_completed: 1, reviews_finished: 0 },
        has_activity: true,
    };
}

describe('the Home page', () => {
    it('offers the way to the whole Library even before anything is finished', () => {
        const wrapper = mount(Home, { props: { recentSessions: [] } });
        const link = wrapper
            .findAll('a')
            .find((anchor) => anchor.text().includes('View all sessions'));

        expect(link?.attributes('href')).toBe(sessionsIndex.url());
    });

    it('says what will appear once a session is finished', () => {
        const wrapper = mount(Home, { props: { recentSessions: [] } });

        expect(wrapper.text()).toContain(
            'Finished sessions will appear here once you complete one.',
        );
    });

    it('lists recent sessions with the same cards as the Library', () => {
        const wrapper = mount(Home, {
            props: { recentSessions: [session(1), session(2)] },
        });

        expect(wrapper.text()).toContain('Topic 1');
        expect(wrapper.text()).toContain('Topic 2');
        expect(wrapper.text()).not.toContain(
            'Finished sessions will appear here',
        );
    });

    it('shows the streak and practice days it is given', () => {
        const wrapper = mount(Home, {
            props: {
                recentSessions: [],
                premium: true,
                progress: {
                    words: 12,
                    phrases: 4,
                    mistakes: 2,
                    grammar_notes: 3,
                    practice_days: 9,
                    current_streak: 2,
                    longest_streak: 4,
                    sessions: 6,
                },
            },
        });

        expect(wrapper.text()).toContain('2 days');
        expect(wrapper.text()).toContain('9');
    });

    it('starts from zeros before anything is practised', () => {
        const wrapper = mount(Home, {
            props: {
                recentSessions: [],
                premium: true,
                progress: zeroProgress(),
            },
        });

        expect(wrapper.text()).toContain('0 days');
        expect(wrapper.text()).toContain('Complete a conversation to begin');
    });

    it('shows one month of daily activity when the server provides it', () => {
        const wrapper = mount(Home, {
            props: {
                recentSessions: [],
                premium: true,
                progress: zeroProgress(),
                dailyActivity: dailyActivity(),
            },
        });

        expect(wrapper.findComponent(DailyActivityCard).exists()).toBe(true);
        expect(wrapper.text()).toContain('Daily activity');
        expect(wrapper.text()).toContain('Conversations completed');
        expect(wrapper.text()).toContain('Reviews finished');
    });

    it('uses a clear heading order and names the daily activity region', () => {
        const wrapper = mount(Home, {
            props: {
                recentSessions: [],
                premium: true,
                progress: zeroProgress(),
                dailyActivity: dailyActivity(),
            },
        });
        const headings = wrapper
            .findAll('h1, h2')
            .map((heading) => heading.text().replace(/\s+/g, ' ').trim());
        const card = wrapper.findComponent(DailyActivityCard);

        expect(headings[0]).toBe('Ready for today’s practice?');
        expect(headings).toContain('Practice summary');
        expect(headings).toContain('Daily activity');
        expect(headings.indexOf('Practice summary')).toBeLessThan(
            headings.indexOf('Daily activity'),
        );
        expect(
            card
                .find(
                    '[role="region"][aria-labelledby="daily-activity-heading"]',
                )
                .exists(),
        ).toBe(true);
        expect(card.find('h2#daily-activity-heading').exists()).toBe(true);
    });

    it('shows no sample progress numbers on Home', () => {
        const wrapper = mount(Home, {
            props: {
                recentSessions: [],
                premium: true,
                progress: {
                    words: 0,
                    phrases: 0,
                    mistakes: 0,
                    grammar_notes: 0,
                    practice_days: 0,
                    current_streak: 0,
                    longest_streak: 0,
                    sessions: 0,
                },
                dailyActivity: dailyActivity(),
            },
        });

        expect(wrapper.text()).toContain('0 days');
        expect(wrapper.text()).not.toContain('learned 18 new words');
        expect(wrapper.text()).not.toContain('Your common mistakes are fading');
    });

    it('keeps a very large streak readable', () => {
        const wrapper = mount(Home, {
            props: {
                recentSessions: [],
                premium: true,
                progress: {
                    words: 0,
                    phrases: 0,
                    mistakes: 0,
                    grammar_notes: 0,
                    practice_days: 123456,
                    current_streak: 98765,
                    longest_streak: 98765,
                    sessions: 0,
                },
            },
        });
        const total = wrapper
            .findAll('p')
            .find((paragraph) => paragraph.text() === '123456');

        expect(wrapper.text()).toContain('98765 days');
        expect(total?.classes()).toContain('break-words');
    });
});
