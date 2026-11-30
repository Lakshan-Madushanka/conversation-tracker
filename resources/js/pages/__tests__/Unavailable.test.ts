import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import Unavailable from '@/pages/errors/Unavailable.vue';
import { home } from '@/routes';

afterEach(() => {
    vi.restoreAllMocks();
});

describe('a page that could not load', () => {
    it('explains the failure, keeps the status, and offers a retry', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        const wrapper = mount(Unavailable, { props: { status: 503 } });
        const retry = wrapper
            .findAll('button')
            .find((button) => button.text().includes('Try again'));

        expect(wrapper.text()).toContain('We couldn’t load this right now');
        expect(wrapper.text()).toContain('Your saved practice is safe');
        expect(wrapper.text()).toContain('status 503');
        expect(wrapper.text()).not.toContain('sample');

        await retry?.trigger('click');

        expect(reload).toHaveBeenCalledOnce();
    });

    it('keeps a way back to Home', () => {
        const wrapper = mount(Unavailable, { props: { status: 500 } });
        const link = wrapper
            .findAll('a')
            .find((anchor) => anchor.text().includes('Go to Home'));

        expect(link?.attributes('href')).toBe(home.url());
    });
});
