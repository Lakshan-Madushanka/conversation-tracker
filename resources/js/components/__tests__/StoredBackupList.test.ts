import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import StoredBackupList from '@/components/StoredBackupList.vue';
import type { StoredBackup } from '@/types/backup';

/** Every delete the list sends, so the test can see which copy it named. */
const deletes: string[] = [];

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: {
        delete: (url: string) => {
            deletes.push(url);
        },
    },
}));

const copies: StoredBackup[] = [
    {
        id: 'first-copy',
        file_name: 'spoken-english-database-2026-12-02-02-00-00-a1b2.zip',
        size_bytes: 4096,
        size_label: '4 KB',
        made_at: '2026-12-02T02:00:00+00:00',
        source: 'scheduled',
        source_label: 'Daily backup',
        available: true,
        download_url: '/settings/backups/first-copy',
        delete_url: '/settings/backups/first-copy',
    },
    {
        id: 'second-copy',
        file_name: 'spoken-english-database-2026-12-01-09-00-00-c3d4.zip',
        size_bytes: 2048,
        size_label: '2 KB',
        made_at: '2026-12-01T09:00:00+00:00',
        source: 'manual',
        source_label: 'Created by you',
        available: true,
        download_url: '/settings/backups/second-copy',
        delete_url: '/settings/backups/second-copy',
    },
];

let mounted: VueWrapper | undefined;

async function openList(): Promise<VueWrapper> {
    mounted = mount(StoredBackupList, {
        attachTo: document.body,
        props: { backups: copies, retentionLimit: 5 },
    });

    await flushPromises();

    return mounted;
}

function buttonWith(text: string): HTMLButtonElement | undefined {
    return [...document.querySelectorAll<HTMLButtonElement>('button')].find(
        (button) => button.textContent?.includes(text),
    );
}

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    deletes.length = 0;
    document.body.innerHTML = '';
});

describe('removing a stored copy', () => {
    it('lists each copy with its date, size and quiet source', async () => {
        const wrapper = await openList();

        expect(wrapper.text()).toContain(
            'spoken-english-database-2026-12-02-02-00-00-a1b2.zip',
        );
        expect(wrapper.text()).toContain('4 KB');
        expect(wrapper.text()).toContain('Daily backup');
        expect(wrapper.text()).toContain('2 KB');
        expect(wrapper.text()).toContain('Created by you');
    });

    it('asks before deleting and names the copy being removed', async () => {
        const wrapper = await openList();

        await wrapper.findAll('button')[0].trigger('click');
        await flushPromises();

        expect(document.body.textContent).toContain('Remove this stored copy?');
        expect(document.body.textContent).toContain(copies[0].file_name);
        expect(document.body.textContent).toContain('It cannot be undone.');
        expect(deletes).toEqual([]);
    });

    it('sends one delete for the copy the learner confirmed', async () => {
        const wrapper = await openList();

        await wrapper.findAll('button')[0].trigger('click');
        await flushPromises();

        buttonWith('Remove copy')?.click();
        await flushPromises();

        expect(deletes).toEqual([copies[0].delete_url]);
    });

    it('leaves everything alone when the learner cancels', async () => {
        const wrapper = await openList();

        await wrapper.findAll('button')[0].trigger('click');
        await flushPromises();

        buttonWith('Cancel')?.click();
        await flushPromises();

        expect(deletes).toEqual([]);
    });
});
