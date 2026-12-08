import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import Forbidden from '@/pages/errors/Forbidden.vue';

afterEach(() => {
    document.body.innerHTML = '';
});

describe('a page the account may not open', () => {
    it('says the area is for administrators without naming what is behind it', () => {
        const text = mount(Forbidden, { attachTo: document.body }).text();

        expect(text).toContain('This area is for administrators');
        expect(text).not.toContain('backup');
    });

    it('keeps the learner on their own way back to export and Home', () => {
        const wrapper = mount(Forbidden, { attachTo: document.body });

        expect(
            wrapper.findAll('a').map((link) => link.attributes('href')),
        ).toEqual(['/settings/export', '/']);
    });
});
