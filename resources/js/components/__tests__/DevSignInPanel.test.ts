import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { router } from '@inertiajs/vue3';
import { nextTick } from 'vue';
import DevSignInPanel from '@/components/DevSignInPanel.vue';

const accounts = [
    {
        id: 8,
        name: 'Learner One',
        email: 'learner-1@example.test',
        role: 'learner' as const,
        role_label: 'Learner',
    },
    {
        id: 3,
        name: 'Admin One',
        email: 'admin-1@example.test',
        role: 'admin' as const,
        role_label: 'Admin',
    },
    {
        id: 9,
        name: 'Learner Two',
        email: 'learner-2@example.test',
        role: 'learner' as const,
        role_label: 'Learner',
    },
];

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('the developer sign-in panel', () => {
    it('shows the default account and posts the specifically selected account', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});

        const wrapper = mount(DevSignInPanel, {
            props: {
                loginUrl: '/laravel-login-link-login',
                accounts,
                defaultAccountId: 8,
            },
            attachTo: document.body,
        });

        expect(wrapper.get('button[aria-haspopup="menu"]').text()).toContain(
            'Learner One',
        );

        wrapper
            .get('button[aria-haspopup="menu"]')
            .element.dispatchEvent(
                new MouseEvent('click', { bubbles: true, button: 0 }),
            );
        await nextTick();

        const items = Array.from(
            document.querySelectorAll<HTMLElement>('[role="menuitem"]'),
        );
        expect(items).toHaveLength(3);
        expect(items[0]?.textContent).toContain('Learner One');
        expect(items[0]?.textContent).toContain('learner-1@example.test');
        expect(items[0]?.textContent).toContain('Learner');
        expect(items[1]?.textContent).toContain('Admin One');
        expect(items[1]?.textContent).toContain('admin-1@example.test');
        expect(items[1]?.textContent).toContain('Admin');
        expect(items[2]?.textContent).toContain('Learner Two');
        expect(items[2]?.textContent).toContain('learner-2@example.test');

        items[1]?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await nextTick();

        expect(post).toHaveBeenCalledWith('/laravel-login-link-login', {
            key: '3',
            user_attributes: JSON.stringify({ role: 'admin' }),
        });

        wrapper.unmount();
    });
});
