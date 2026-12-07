import { mount, type VueWrapper } from '@vue/test-utils';
import type { Slots } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import UserMenu from '@/components/UserMenu.vue';
import { logout } from '@/routes';
import { account, security } from '@/routes/settings';

const posts = vi.hoisted(() => [] as string[]);

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { h } = await import('vue');

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        usePage: () => ({
            props: { auth: { user: { name: 'Aiko Tanaka' } } },
        }),
        Link: {
            name: 'Link',
            props: ['href'],
            setup(props: { href: string }, { slots }: { slots: Slots }) {
                return () => h('a', { href: props.href }, slots.default?.());
            },
        },
        router: {
            post: (url: string) => {
                posts.push(url);
            },
        },
    };
});

let mounted: VueWrapper | undefined;

async function openMenu(compact = false): Promise<HTMLElement[]> {
    mounted = mount(UserMenu, {
        attachTo: document.body,
        props: { compact },
    });

    mounted.get('button').element.click();
    await mounted.vm.$nextTick();
    await mounted.vm.$nextTick();

    return [...document.querySelectorAll<HTMLElement>('[role="menuitem"]')];
}

function itemWith(items: HTMLElement[], text: string): HTMLElement | undefined {
    return items.find((item) => item.textContent?.includes(text));
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    posts.length = 0;
    document.body.innerHTML = '';
});

describe('the learner menu', () => {
    it('shows the learner’s name and names itself for screen readers', () => {
        mounted = mount(UserMenu);

        const trigger = mounted.get('button');

        expect(trigger.text()).toContain('Aiko Tanaka');
        expect(trigger.attributes('aria-label')).toBe('Account menu');
    });

    it('falls back to an icon-only trigger when compact', () => {
        mounted = mount(UserMenu, { props: { compact: true } });

        const trigger = mounted.get('button');

        expect(trigger.text()).not.toContain('Aiko Tanaka');
        expect(trigger.attributes('aria-label')).toBe('Account menu');
    });

    it('offers Account, Security and Sign out', async () => {
        const items = await openMenu();

        expect(items.map((item) => item.textContent?.trim())).toEqual([
            'Account',
            'Security',
            'Sign out',
        ]);

        expect(itemWith(items, 'Account')?.getAttribute('href')).toBe(
            account.url(),
        );
        expect(itemWith(items, 'Security')?.getAttribute('href')).toBe(
            security.url(),
        );
    });

    it('signs out through the logout address', async () => {
        const items = await openMenu();

        itemWith(items, 'Sign out')?.click();
        await mounted?.vm.$nextTick();

        expect(posts).toEqual([logout.url()]);
    });
});
