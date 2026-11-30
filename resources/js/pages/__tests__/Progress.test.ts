import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import MistakesChart from '@/components/progress/MistakesChart.vue';
import ReviewActivity from '@/components/progress/ReviewActivity.vue';
import StatTile from '@/components/StatTile.vue';
import WeeklySummaryCard from '@/components/progress/WeeklySummaryCard.vue';
import Index from '@/pages/progress/Index.vue';
import { create as sessionsCreate } from '@/routes/sessions';
import type {
    ProgressHighlight,
    ProgressMistakes,
    ProgressNumbers,
    ProgressReviewActivity,
    ProgressWeeklySummary,
} from '@/types';

function numbers(overrides: Partial<ProgressNumbers> = {}): ProgressNumbers {
    return {
        words: 12,
        phrases: 4,
        mistakes: 2,
        grammar_notes: 3,
        practice_days: 9,
        current_streak: 2,
        longest_streak: 4,
        sessions: 6,
        ...overrides,
    };
}

const weeks = [
    { key: '2026-09-21', label: '21–27 September 2026', short_label: '21 Sep' },
    {
        key: '2026-09-28',
        label: '28 September–4 October 2026',
        short_label: '28 Sep',
    },
    { key: '2026-10-05', label: '5–11 October 2026', short_label: '5 Oct' },
    { key: '2026-10-12', label: '12–18 October 2026', short_label: '12 Oct' },
    { key: '2026-10-19', label: '19–25 October 2026', short_label: '19 Oct' },
    {
        key: '2026-10-26',
        label: '26 October–1 November 2026',
        short_label: '26 Oct',
    },
];

function mistakes(overrides: Partial<ProgressMistakes> = {}): ProgressMistakes {
    return {
        weeks,
        series: [
            {
                key: 'said|correction',
                said: 'I go',
                correction: 'I went',
                total: 3,
                weeks: [0, 0, 0, 1, 0, 2],
            },
            {
                key: 'another|correction',
                said: 'I seen',
                correction: 'I saw',
                total: 2,
                weeks: [0, 0, 1, 0, 1, 0],
            },
        ],
        has_any: true,
        has_data: true,
        has_trend: true,
        ...overrides,
    };
}

const emptyMistakes = (): ProgressMistakes =>
    mistakes({
        series: [],
        has_any: false,
        has_data: false,
        has_trend: false,
    });

function summary(
    overrides: Partial<ProgressWeeklySummary> = {},
): ProgressWeeklySummary {
    return {
        week: {
            key: '2026-10-26',
            label: '26 October–1 November 2026',
            is_current: true,
        },
        sessions: 2,
        words: 5,
        phrases: 2,
        grammar_notes: 1,
        mistake_appearances: 2,
        previous_mistake_appearances: 4,
        ...overrides,
    };
}

const highlight: ProgressHighlight = { kind: 'longest_streak', days: 4 };

function reviewActivity(
    overrides: Partial<ProgressReviewActivity> = {},
): ProgressReviewActivity {
    return {
        items_practised: 12,
        review_days: 5,
        reviews_finished: 4,
        ...overrides,
    };
}

/** Mount the page with a complete, typical set of props. */
function page(
    overrides: {
        progress?: ProgressNumbers;
        mistakes?: ProgressMistakes;
        weekly_summary?: ProgressWeeklySummary | null;
        highlight?: ProgressHighlight | null;
        review_activity?: ProgressReviewActivity;
    } = {},
) {
    return mount(Index, {
        props: {
            progress: numbers(),
            mistakes: mistakes(),
            weekly_summary: summary(),
            highlight,
            review_activity: reviewActivity(),
            ...overrides,
        },
    });
}

describe('the Progress page', () => {
    it('shows the session-derived numbers it is given', () => {
        const tiles = page().findAllComponents(StatTile);

        expect(
            tiles
                .find((tile) => tile.props('label') === 'Sessions')
                ?.props('value'),
        ).toBe(6);
        expect(
            tiles
                .find((tile) => tile.props('label') === 'Words')
                ?.props('value'),
        ).toBe(12);
        expect(
            tiles
                .find((tile) => tile.props('label') === 'Phrases')
                ?.props('value'),
        ).toBe(4);
        expect(
            tiles
                .find((tile) => tile.props('label') === 'Grammar')
                ?.props('value'),
        ).toBe(3);
        expect(
            tiles
                .find((tile) => tile.props('label') === 'Total practice days')
                ?.props('value'),
        ).toBe(9);
    });

    it('uses day wording that reads naturally', () => {
        const oneDay = page({
            progress: numbers({ current_streak: 1 }),
        });
        const twoDays = page({
            progress: numbers({ current_streak: 2 }),
        });

        expect(oneDay.text()).toContain('1 day');
        expect(oneDay.text()).not.toContain('1 days');
        expect(twoDays.text()).toContain('2 days');
    });

    it('explains where progress starts when nothing is practised', () => {
        const wrapper = page({
            progress: numbers({
                words: 0,
                phrases: 0,
                mistakes: 0,
                grammar_notes: 0,
                practice_days: 0,
                current_streak: 0,
                longest_streak: 0,
                sessions: 0,
            }),
            mistakes: emptyMistakes(),
            weekly_summary: null,
            highlight: null,
        });
        const link = wrapper
            .findAll('a')
            .find((anchor) => anchor.text().includes('Start a session'));

        expect(wrapper.text()).toContain('Your progress starts here');
        expect(wrapper.text()).toContain('Complete a conversation');
        expect(wrapper.text()).toContain('Notebook entries');
        expect(link?.attributes('href')).toBe(sessionsCreate.url());
    });

    it('keeps the empty state out of the way once a session is finished', () => {
        const wrapper = page();

        expect(wrapper.text()).not.toContain('Your progress starts here');
        expect(wrapper.text()).not.toContain('Start a session');
    });

    it('keeps the empty state out of the way once a day is practised', () => {
        const wrapper = page({
            progress: numbers({
                words: 0,
                phrases: 0,
                practice_days: 1,
                current_streak: 1,
                longest_streak: 1,
                sessions: 0,
            }),
            mistakes: emptyMistakes(),
            weekly_summary: null,
            highlight: null,
        });

        expect(wrapper.text()).not.toContain('Your progress starts here');
    });

    it('does not show the old sample chart or summary', () => {
        const wrapper = page();

        expect(wrapper.text()).not.toContain('Your common mistakes are fading');
        expect(wrapper.text()).not.toContain('learned 18 new words');
    });

    it('shows the mistakes chart with a plain-text summary and the same values', () => {
        const wrapper = page();
        const chart = wrapper.findComponent(MistakesChart);

        expect(chart.exists()).toBe(true);
        expect(chart.text()).toContain('Mistakes over time');
        expect(chart.text()).toContain(
            'Showing your 2 most common mistakes across the last 6 weeks',
        );
        expect(chart.text()).toContain('I go → I went');
        expect(chart.text()).toContain('I seen → I saw');
        expect(chart.find('table').text()).toContain('19–25 October 2026');
        expect(chart.find('table').text()).toContain('Total');
    });

    it('keeps the screen-reader table out of the page width', () => {
        const table = page().findComponent(MistakesChart).find('table');

        expect(table.classes()).not.toContain('sr-only');
        expect(table.element.parentElement?.classList.contains('sr-only')).toBe(
            true,
        );
    });

    it('labels each chart column with the week it covers', () => {
        const chart = page().findComponent(MistakesChart);
        const lastWeek = chart.find('[data-week="2026-10-26"]');

        expect(lastWeek.text().replace(/\s+/g, ' ').trim()).toBe(
            '26 Oct– 1 Nov',
        );
        expect(lastWeek.attributes('title')).toBe('26 October–1 November 2026');
        expect(chart.find('[data-week="2026-09-21"]').text()).toContain(
            '27 Sep',
        );
    });

    it('says plainly when there are no mistakes at all', () => {
        const chart = page({ mistakes: emptyMistakes() }).findComponent(
            MistakesChart,
        );

        expect(chart.text()).toContain('No session mistakes yet');
        expect(chart.text()).not.toContain('Mistakes appeared');
        expect(chart.find('table').exists()).toBe(false);
    });

    it('does not draw a trend from a single week of mistakes', () => {
        const chart = page({
            mistakes: mistakes({
                series: [
                    {
                        key: 'said|correction',
                        said: 'I go',
                        correction: 'I went',
                        total: 1,
                        weeks: [0, 0, 0, 0, 0, 1],
                    },
                ],
                has_trend: false,
            }),
        }).findComponent(MistakesChart);

        expect(chart.text()).toContain('no trend to read yet');
        expect(chart.find('table').exists()).toBe(true);
    });

    it('shows the weekly summary for the week it actually covers', () => {
        const card = page().findComponent(WeeklySummaryCard);

        expect(card.exists()).toBe(true);
        expect(card.text()).toContain('This week');
        expect(card.text()).toContain('26 October–1 November 2026');
        expect(card.text()).toContain('2');
        expect(card.text()).toContain('Collected');
    });

    it('keeps the weekly summary as valid term and description pairs', () => {
        const list = page().findComponent(WeeklySummaryCard).find('dl');

        expect(list.exists()).toBe(true);
        expect(list.element.children).toHaveLength(4);
        expect(
            Array.from(list.element.children).every((group) =>
                Array.from(group.children).every(
                    (node, index) =>
                        (index === 0 && node.tagName === 'DT') ||
                        (index === 1 && node.tagName === 'DD'),
                ),
            ),
        ).toBe(true);
    });

    it('labels a returned learner’s summary as the most recent week', () => {
        const card = page({
            weekly_summary: summary({
                week: {
                    key: '2026-10-12',
                    label: '12–18 October 2026',
                    is_current: false,
                },
            }),
        }).findComponent(WeeklySummaryCard);

        expect(card.text()).toContain(
            'Most recent week with a finished session',
        );
        expect(card.text()).toContain('12–18 October 2026');
        expect(card.text()).not.toContain('This week');
    });

    it('compares mistake appearances without claiming anything was fixed', () => {
        const down = page().findComponent(WeeklySummaryCard).text();
        const up = page({
            weekly_summary: summary({ mistake_appearances: 6 }),
        })
            .findComponent(WeeklySummaryCard)
            .text();
        const same = page({
            weekly_summary: summary({ mistake_appearances: 4 }),
        })
            .findComponent(WeeklySummaryCard)
            .text();

        expect(down).toContain('down from 4 times the week before');
        expect(up).toContain('up from 4 times the week before');
        expect(same).toContain('the same as the week before');
        expect(up).not.toContain('fixed');
        expect(up).not.toContain('learned');
        expect(up).not.toContain('mastered');
    });

    it('avoids a false comparison when the previous week has no mistakes', () => {
        const card = page({
            weekly_summary: summary({ previous_mistake_appearances: null }),
        }).findComponent(WeeklySummaryCard);

        expect(card.text()).toContain('Mistakes were noted 2 times this week');
        expect(card.text()).not.toContain('down from');
        expect(card.text()).not.toContain('up from');
    });

    it('shows a longest-streak highlight drawn from real data', () => {
        const card = page().findComponent(WeeklySummaryCard);

        expect(card.text()).toContain('Your longest streak so far is 4 days.');
    });

    it('shows a weekly mistake-total highlight instead of a streak', () => {
        const card = page({
            highlight: {
                kind: 'weekly_mistakes_down',
                previous: 4,
                current: 2,
            },
        }).findComponent(WeeklySummaryCard);

        expect(card.text()).toContain(
            'Mistakes appeared 2 times this week, down from 4 times the week before.',
        );
        expect(card.text()).not.toContain('recurring mistake');
        expect(card.text()).not.toContain('longest streak');
    });

    it('shows a busiest-week highlight with the week it covers', () => {
        const card = page({
            highlight: {
                kind: 'busiest_week',
                sessions: 3,
                week: { key: '2026-10-12', label: '12–18 October 2026' },
            },
        }).findComponent(WeeklySummaryCard);

        expect(card.text()).toContain(
            'Your busiest week so far had 3 finished sessions (12–18 October 2026).',
        );
    });

    it('shows no highlight when the data cannot support one', () => {
        const card = page({ highlight: null }).findComponent(WeeklySummaryCard);

        expect(card.text()).not.toContain('longest streak');
        expect(card.text()).not.toContain('busiest week');
        expect(card.text()).not.toContain('recurring mistake appeared');
    });

    it('hides the weekly card when there is no finished session to summarise', () => {
        const wrapper = page({
            weekly_summary: null,
            highlight: null,
        });

        expect(wrapper.findComponent(WeeklySummaryCard).exists()).toBe(false);
        expect(wrapper.findComponent(MistakesChart).exists()).toBe(true);
    });

    it('shows items practised, review days and reviews finished', () => {
        const activity = page().findComponent(ReviewActivity);
        const tiles = activity.findAllComponents(StatTile);

        expect(activity.text()).toContain('Every rating you gave');
        expect(
            tiles
                .find((tile) => tile.props('label') === 'Items practised')
                ?.props('value'),
        ).toBe(12);
        expect(
            tiles
                .find((tile) => tile.props('label') === 'Review days')
                ?.props('value'),
        ).toBe(5);
        expect(
            tiles
                .find((tile) => tile.props('label') === 'Reviews finished')
                ?.props('value'),
        ).toBe(4);
    });

    it('says plainly when there is no review activity yet', () => {
        const activity = page({
            review_activity: reviewActivity({
                items_practised: 0,
                review_days: 0,
                reviews_finished: 0,
            }),
        }).findComponent(ReviewActivity);

        expect(activity.text()).toContain(
            'Your review activity will appear here',
        );
        expect(activity.findAllComponents(StatTile)).toHaveLength(0);
    });

    it('keeps review practice visible for a notebook-only learner', () => {
        const wrapper = page({
            progress: numbers({
                words: 0,
                phrases: 0,
                mistakes: 0,
                grammar_notes: 0,
                practice_days: 0,
                current_streak: 0,
                longest_streak: 0,
                sessions: 0,
            }),
            mistakes: emptyMistakes(),
            weekly_summary: null,
            highlight: null,
        });

        expect(wrapper.text()).toContain('Review practice');
        expect(wrapper.findComponent(ReviewActivity).exists()).toBe(true);
    });

    it('describes review practice as practice, never as learned', () => {
        const text = page().text().toLowerCase();

        expect(text).toContain('separate from session totals and your streak');
        expect(text).not.toContain('learned');
        expect(text).not.toContain('mastered');
    });

    it('uses one clear heading order with a name for every section', () => {
        const wrapper = page();
        const headings = wrapper
            .findAll('h1, h2, h3')
            .map((heading) => heading.text().replace(/\s+/g, ' ').trim());

        expect(headings[0]).toBe('Progress');
        expect(headings).toContain('Practice');
        expect(headings).toContain('Collected in sessions');
        expect(headings).toContain('Mistakes and weekly activity');
        expect(headings).toContain('Mistakes over time');
        expect(headings).toContain('Review practice');
        expect(headings.indexOf('Practice')).toBeLessThan(
            headings.indexOf('Mistakes over time'),
        );
        expect(headings.indexOf('Mistakes over time')).toBeLessThan(
            headings.indexOf('Review practice'),
        );

        for (const section of wrapper.findAll('section[aria-labelledby]')) {
            const id = section.attributes('aria-labelledby');

            expect(id).toBeTruthy();
            expect(wrapper.find(`#${id}`).exists()).toBe(true);
        }

        expect(
            wrapper
                .findComponent(MistakesChart)
                .find('h3#mistakes-heading')
                .exists(),
        ).toBe(true);
        expect(
            wrapper
                .findComponent(WeeklySummaryCard)
                .find('h3#weekly-summary-heading')
                .exists(),
        ).toBe(true);
    });

    it('keeps chart values in text while hiding decorative bars', () => {
        const chart = page().findComponent(MistakesChart);

        expect(chart.text()).toContain('I go → I went');
        expect(chart.text()).toContain('I seen → I saw');
        expect(chart.find('table').text()).toContain('I go → I went');
        expect(chart.find('table').text()).toContain('3');
        expect(chart.findAll('[aria-hidden="true"]').length).toBeGreaterThan(0);
    });

    it('keeps long mistakes and large totals readable', () => {
        const longSaid = 'I have been meaning to tell you about this';
        const longCorrection = 'I meant to tell you about this';
        const wrapper = page({
            progress: numbers({ words: 1234567, practice_days: 987654 }),
            mistakes: mistakes({
                series: [
                    {
                        key: 'long|correction',
                        said: longSaid,
                        correction: longCorrection,
                        total: 1234,
                        weeks: [0, 0, 0, 0, 0, 1234],
                    },
                ],
            }),
        });
        const total = wrapper
            .findAll('p')
            .find((paragraph) => paragraph.text() === '1234567');
        const mistake = wrapper
            .findComponent(MistakesChart)
            .findAll('p')
            .find(
                (paragraph) =>
                    paragraph.text() === `${longSaid} → ${longCorrection}`,
            );

        expect(wrapper.text()).toContain('1234567');
        expect(wrapper.text()).toContain(`${longSaid} → ${longCorrection}`);
        expect(total?.classes()).toContain('break-words');
        expect(mistake?.classes()).toContain('break-words');
    });

    it('names the empty review card instead of leaving an unlabelled region', () => {
        const wrapper = page({
            review_activity: reviewActivity({
                items_practised: 0,
                review_days: 0,
                reviews_finished: 0,
            }),
        });
        const activity = wrapper.findComponent(ReviewActivity);
        const card = activity.find('[role="region"]');
        const id = card.attributes('aria-labelledby');

        expect(id).toBe('review-activity-empty-heading');
        expect(activity.find(`h3#${id}`).text()).toBe(
            'Your review activity will appear here',
        );
    });
});
