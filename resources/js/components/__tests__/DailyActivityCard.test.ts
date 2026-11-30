import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import DailyActivityCard from '@/components/home/DailyActivityCard.vue';
import { home } from '@/routes';
import type { DailyActivity, DailyActivityDay } from '@/types';

function day(
    dayNumber: number,
    conversations = 0,
    reviews = 0,
): DailyActivityDay {
    const key = `2026-11-${String(dayNumber).padStart(2, '0')}`;

    return {
        key,
        day: dayNumber,
        weekday: 'Sun',
        label: `Sun ${dayNumber} Nov`,
        conversations_completed: conversations,
        reviews_finished: reviews,
    };
}

function activity(overrides: Partial<DailyActivity> = {}): DailyActivity {
    const days = Array.from({ length: 30 }, (_, index) => day(index + 1));

    days[4] = day(5, 2, 0);
    days[5] = day(6, 1, 1);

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
        days,
        totals: {
            conversations_completed: 3,
            reviews_finished: 1,
        },
        has_activity: true,
        ...overrides,
    };
}

afterEach(() => {
    vi.restoreAllMocks();
});

describe('the Daily activity card', () => {
    it('names both series and never adds them into one score', () => {
        const wrapper = mount(DailyActivityCard, {
            props: { activity: activity() },
        });

        expect(wrapper.text()).toContain('Conversations completed');
        expect(wrapper.text()).toContain('Reviews finished');
        expect(wrapper.text()).toContain(
            'In November 2026, 3 conversations were completed and 1 review was finished.',
        );
        expect(wrapper.text()).not.toContain('total score');
    });

    it('offers the same values in a table with named columns', () => {
        const wrapper = mount(DailyActivityCard, {
            props: { activity: activity() },
        });
        const table = wrapper.find('table');
        const rows = table.findAll('tbody tr');

        expect(table.text()).toContain('Conversations completed');
        expect(table.text()).toContain('Reviews finished');
        expect(rows).toHaveLength(30);
        expect(rows[4]?.text()).toContain('Sun 5 Nov');
        expect(rows[4]?.text()).toContain('2');
        expect(rows[5]?.text()).toContain('1');
    });

    it('keeps the screen-reader table out of the page width', () => {
        const table = mount(DailyActivityCard, {
            props: { activity: activity() },
        }).find('table');

        expect(table.classes()).not.toContain('sr-only');
        expect(table.element.parentElement?.classList.contains('sr-only')).toBe(
            true,
        );
    });

    it('shows every day of the month so gaps are visible', () => {
        const wrapper = mount(DailyActivityCard, {
            props: { activity: activity() },
        });

        expect(wrapper.findAll('[data-day]')).toHaveLength(30);
        expect(wrapper.find('[data-day="2026-11-01"]').exists()).toBe(true);
        expect(wrapper.find('[data-day="2026-11-30"]').exists()).toBe(true);
    });

    it('scrolls its day columns inside the card on a phone', () => {
        const chart = mount(DailyActivityCard, {
            props: { activity: activity() },
        }).find('[data-daily-activity-chart]');

        expect(chart.classes()).toContain('overflow-x-auto');
    });

    it('shows a calm empty month without invented bars', () => {
        const empty = activity({
            days: Array.from({ length: 30 }, (_, index) => day(index + 1)),
            totals: { conversations_completed: 0, reviews_finished: 0 },
            has_activity: false,
        });
        const wrapper = mount(DailyActivityCard, {
            props: { activity: empty },
        });

        expect(wrapper.text()).toContain(
            'No conversations or reviews are recorded for November 2026.',
        );
        expect(wrapper.findAll('[data-series]')).toHaveLength(0);
        expect(wrapper.findAll('[data-day]')).toHaveLength(30);
    });

    it('draws the two series in their own bars', () => {
        const wrapper = mount(DailyActivityCard, {
            props: { activity: activity() },
        });

        expect(wrapper.findAll('[data-series="conversations"]')).toHaveLength(
            2,
        );
        expect(wrapper.findAll('[data-series="reviews"]')).toHaveLength(1);
    });

    it('offers the previous month and never a future one', () => {
        const wrapper = mount(DailyActivityCard, {
            props: { activity: activity() },
        });
        const links = wrapper.findAll('a');

        expect(
            links.some(
                (link) =>
                    link.attributes('href') ===
                    home.url({ query: { month: '2026-10' } }),
            ),
        ).toBe(true);
        expect(
            links.some((link) =>
                link.attributes('href')?.includes('month=2026-12'),
            ),
        ).toBe(false);
        expect(
            wrapper
                .find('button[aria-label="A later month is not available"]')
                .exists(),
        ).toBe(true);
    });

    it('offers the next month when an older month is shown', () => {
        const wrapper = mount(DailyActivityCard, {
            props: {
                activity: activity({
                    month: {
                        key: '2026-10',
                        label: 'October 2026',
                        year: 2026,
                        month: 10,
                        is_current: false,
                    },
                    previous_month: '2026-09',
                    next_month: '2026-11',
                }),
            },
        });

        expect(
            wrapper
                .findAll('a')
                .some(
                    (link) =>
                        link.attributes('href') ===
                        home.url({ query: { month: '2026-11' } }),
                ),
        ).toBe(true);
    });

    it('chooses a month and year directly through a named, focused control', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        const destroy = vi.spyOn(router, 'delete').mockImplementation(() => {});
        const wrapper = mount(DailyActivityCard, {
            props: { activity: activity() },
        });
        const picker = wrapper.find('[data-month-picker]');

        expect(
            wrapper
                .find(
                    '[role="region"][aria-labelledby="daily-activity-heading"]',
                )
                .exists(),
        ).toBe(true);
        expect(wrapper.find('label[for="daily-activity-month"]').text()).toBe(
            'Choose a month and year',
        );
        expect(
            wrapper.find('a[aria-label="Show the previous month"]').exists(),
        ).toBe(true);
        expect(
            wrapper
                .find('button[aria-label="A later month is not available"]')
                .exists(),
        ).toBe(true);
        expect(picker.attributes('max')).toBe('2026-11');
        expect(picker.classes()).toContain('focus-visible:ring-3');
        expect((picker.element as HTMLInputElement).value).toBe('2026-11');

        (picker.element as HTMLInputElement).value = '2026-10';
        await picker.trigger('change');

        expect(get).toHaveBeenCalledWith(
            home.url({ query: { month: '2026-10' } }),
            {},
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }),
        );
        expect(post).not.toHaveBeenCalled();
        expect(destroy).not.toHaveBeenCalled();
    });

    it('announces its totals and hides its decorative bars from screen readers', () => {
        const wrapper = mount(DailyActivityCard, {
            props: {
                activity: activity({
                    days: [day(1, 1200, 3400)],
                    totals: {
                        conversations_completed: 1200,
                        reviews_finished: 3400,
                    },
                }),
            },
        });
        const summary = wrapper.find('[aria-live="polite"]');

        expect(summary.text()).toBe(
            'In November 2026, 1200 conversations were completed and 3400 reviews were finished.',
        );
        expect(wrapper.text()).toContain('Conversations completed');
        expect(wrapper.text()).toContain('Reviews finished');
        expect(
            wrapper
                .find('[data-day="2026-11-01"] [aria-hidden="true"]')
                .exists(),
        ).toBe(true);
        expect(wrapper.find('table').text()).toContain('1200');
        expect(wrapper.find('table').text()).toContain('3400');
    });
});
