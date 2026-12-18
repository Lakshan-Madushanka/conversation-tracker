import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { mount } from '@vue/test-utils';
import CollectionSearch from '@/components/CollectionSearch.vue';

describe('the collection search', () => {
    afterEach(() => {
        vi.useRealTimers();
    });

    it('replaces a focused pending search when its tab scope changes', async () => {
        vi.useFakeTimers();

        const wrapper = mount(CollectionSearch, {
            attachTo: document.body,
            props: {
                modelValue: 'soup',
                scopeKey: 'vocabulary',
            },
        });
        const input = wrapper.get('input');

        input.element.focus();
        await input.setValue('tea');
        await wrapper.setProps({
            modelValue: 'coffee',
            scopeKey: 'phrases',
        });

        expect(input.element.value).toBe('coffee');

        vi.advanceTimersByTime(350);

        expect(wrapper.emitted('search')).toBeUndefined();
        wrapper.unmount();
    });
});
