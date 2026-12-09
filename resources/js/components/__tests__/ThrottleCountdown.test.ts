import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import ThrottleCountdown from '@/components/ThrottleCountdown.vue';

describe('the throttle countdown', () => {
    it('shows the ticking wait to sighted learners only', () => {
        const line = mount(ThrottleCountdown, {
            props: { active: true, label: 'Try again in 42s' },
        }).find('p');

        expect(line.text()).toBe('Try again in 42s');
        expect(line.attributes('aria-hidden')).toBe('true');
        expect(line.attributes('aria-live')).toBeUndefined();
    });

    it('says nothing once the wait is over', () => {
        const line = mount(ThrottleCountdown, {
            props: { active: false, label: '' },
        });

        expect(line.find('p').exists()).toBe(false);
    });
});
