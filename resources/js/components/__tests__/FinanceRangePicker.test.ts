import { nextTick } from 'vue';
import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import FinanceRangePicker from '@/components/finance/FinanceRangePicker.vue';

function buttonByLabel(
    root: ParentNode,
    label: string,
): HTMLButtonElement | null {
    return root.querySelector<HTMLButtonElement>(
        `button[aria-label="${label}"]`,
    );
}

function yearButton(root: ParentNode, year: string): HTMLButtonElement | null {
    return (
        Array.from(root.querySelectorAll<HTMLButtonElement>('button')).find(
            (button) =>
                button.textContent?.trim() === year &&
                button.hasAttribute('aria-pressed'),
        ) ?? null
    );
}

afterEach(() => {
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('the finance range picker', () => {
    it('lets By day choose one month and disables future months', async () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date(2026, 5, 15, 12));

        const wrapper = mount(FinanceRangePicker, {
            attachTo: document.body,
            props: {
                period: 'day',
                selection: { month: '2026-06' },
            },
        });

        await wrapper
            .find('button[aria-label="Month: June 2026"]')
            .trigger('click');

        expect(buttonByLabel(document.body, 'Jul 2026')?.disabled).toBe(true);
        expect(buttonByLabel(document.body, 'Jun 2026')?.disabled).toBe(false);
        expect(buttonByLabel(document.body, 'Next year')?.disabled).toBe(true);

        buttonByLabel(document.body, 'Jul 2026')?.click();
        await nextTick();

        expect(wrapper.emitted('change')).toBeUndefined();

        const may = buttonByLabel(document.body, 'May 2026');

        expect(may?.disabled).toBe(false);

        may?.click();
        await nextTick();

        expect(wrapper.emitted('change')).toEqual([[{ month: '2026-05' }]]);

        wrapper.unmount();
    });

    it('keeps By week start at or before the chosen end month', async () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date(2026, 11, 16, 12));

        const wrapper = mount(FinanceRangePicker, {
            attachTo: document.body,
            props: {
                period: 'week',
                selection: { from_month: '2026-03', to_month: '2026-04' },
            },
        });

        await wrapper
            .find('button[aria-label="From month: March 2026"]')
            .trigger('click');

        expect(buttonByLabel(document.body, 'May 2026')?.disabled).toBe(true);
        expect(buttonByLabel(document.body, 'Apr 2026')?.disabled).toBe(false);

        wrapper.unmount();
    });

    it('keeps By week end within ordering and the 24 month span', async () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date(2026, 11, 16, 12));

        const wrapper = mount(FinanceRangePicker, {
            attachTo: document.body,
            props: {
                period: 'week',
                selection: { from_month: '2026-03', to_month: '2026-04' },
            },
        });

        await wrapper
            .find('button[aria-label="To month: April 2026"]')
            .trigger('click');

        expect(buttonByLabel(document.body, 'Feb 2026')?.disabled).toBe(true);
        expect(buttonByLabel(document.body, 'Mar 2026')?.disabled).toBe(false);
        expect(buttonByLabel(document.body, 'May 2026')?.disabled).toBe(false);

        buttonByLabel(document.body, 'May 2026')?.click();
        await nextTick();

        expect(wrapper.emitted('change')).toEqual([
            [{ from_month: '2026-03', to_month: '2026-05' }],
        ]);

        wrapper.unmount();
    });

    it('bounds By month years to the 10 year window and emits the new end', async () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date(2026, 11, 16, 12));

        const wrapper = mount(FinanceRangePicker, {
            attachTo: document.body,
            props: {
                period: 'month',
                selection: { from_year: '2024', to_year: '2026' },
            },
        });

        await wrapper
            .find('button[aria-label="From year: 2024"]')
            .trigger('click');

        expect(yearButton(document.body, '2017')).not.toBeNull();
        expect(yearButton(document.body, '2016')).toBeNull();
        expect(yearButton(document.body, '2027')).toBeNull();

        const selectedYear = yearButton(document.body, '2025');

        selectedYear?.click();
        await nextTick();

        expect(wrapper.emitted('change')).toEqual([
            [{ from_year: '2025', to_year: '2026' }],
        ]);

        await wrapper
            .find('button[aria-label="To year: 2026"]')
            .trigger('click');

        expect(yearButton(document.body, '2023')).toBeNull();
        expect(yearButton(document.body, '2024')).not.toBeNull();
        expect(yearButton(document.body, '2026')).not.toBeNull();

        wrapper.unmount();
    });
});
