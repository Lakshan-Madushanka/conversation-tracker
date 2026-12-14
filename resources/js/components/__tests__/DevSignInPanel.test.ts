import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { router } from '@inertiajs/vue3';
import { nextTick } from 'vue';
import DevSignInPanel from '@/components/DevSignInPanel.vue';

const roles = [
    { value: 'learner' as const, label: 'Learner' },
    { value: 'admin' as const, label: 'Admin' },
];

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('the developer sign-in panel', () => {
    it('lists every role and posts the chosen one as the package payload', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});

        const wrapper = mount(DevSignInPanel, {
            props: { loginUrl: '/laravel-login-link-login', roles },
            attachTo: document.body,
        });

        wrapper
            .get('button[aria-haspopup="menu"]')
            .element.dispatchEvent(
                new MouseEvent('click', { bubbles: true, button: 0 }),
            );
        await nextTick();

        const items = Array.from(
            document.querySelectorAll<HTMLElement>('[role="menuitem"]'),
        );
        expect(items.map((item) => item.textContent?.trim())).toEqual([
            'Sign in as Learner',
            'Sign in as Admin',
        ]);

        items[1]?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await nextTick();

        expect(post).toHaveBeenCalledWith('/laravel-login-link-login', {
            user_attributes: JSON.stringify({ role: 'admin' }),
        });

        wrapper.unmount();
    });
});
