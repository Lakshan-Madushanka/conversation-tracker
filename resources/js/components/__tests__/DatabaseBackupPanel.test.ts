import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import DatabaseBackupPanel from '@/components/DatabaseBackupPanel.vue';

vi.mock('vue-sonner', () => ({
    toast: { success: vi.fn(), error: vi.fn() },
}));

const MARKER = 'database_backup_done';

function mountPanel(
    overrides: Partial<{
        lastBackupAt: string | null;
        backupError: string | null;
        csrfToken: string;
    }> = {},
) {
    return mount(DatabaseBackupPanel, {
        props: {
            lastBackupAt: null,
            backupError: null,
            csrfToken: 'test-token',
            ...overrides,
        },
    });
}

function actionButton(wrapper: ReturnType<typeof mountPanel>) {
    return wrapper.get('button[type="submit"]');
}

/**
 * The real marker arrives scoped to /settings/export, which a test page at `/`
 * never reads, so the tests leave it at the default path and clear both.
 */
function clearMarkerCookie(): void {
    document.cookie = `${MARKER}=; max-age=0`;
    document.cookie = `${MARKER}=; path=/settings/export; max-age=0`;
}

beforeEach(() => {
    vi.clearAllMocks();
    vi.useFakeTimers();
});

afterEach(() => {
    clearMarkerCookie();
    vi.useRealTimers();
    vi.restoreAllMocks();
});

describe('what the panel promises', () => {
    it('says the file is the whole database, not the export scope', () => {
        const wrapper = mountPanel();

        expect(wrapper.text()).toContain('Database backup');
        expect(wrapper.text()).toContain('complete copy of the whole database');
        expect(wrapper.text()).toContain(
            'not limited to the export scope chosen above',
        );
    });

    it('is a different action from the spreadsheet download', () => {
        const wrapper = mountPanel();

        expect(wrapper.get('form').attributes('action')).toBe(
            '/settings/backup',
        );
        expect(wrapper.text()).toContain(
            'different file from the spreadsheet export',
        );
        expect(wrapper.text()).not.toContain('Download');
    });

    it('says nothing in the learning data changes when a copy is made', () => {
        expect(mountPanel().text()).toContain(
            'nothing in your learning data changes',
        );
    });

    it('repeats the shared last backup date once one exists', () => {
        expect(mountPanel().text()).toContain('No backup yet.');
        expect(
            mountPanel({ lastBackupAt: '2026-11-30T09:00:00+00:00' }).text(),
        ).toContain('Last backup:');
    });
});

describe('the backup action', () => {
    it('posts a real form with the session token', () => {
        const wrapper = mountPanel();
        const form = wrapper.get('form').element as HTMLFormElement;

        expect(form.getAttribute('method')).toBe('post');
        expect(wrapper.get('input[name="_token"]').attributes('value')).toBe(
            'test-token',
        );
        expect(new FormData(form).get('_token')).toBe('test-token');
        expect(actionButton(wrapper).text()).toContain(
            'Create database backup',
        );
    });

    it('stays reachable by keyboard and announces what it is doing', async () => {
        const wrapper = mountPanel();
        const button = actionButton(wrapper);

        expect(button.attributes('type')).toBe('submit');
        expect(wrapper.get('[role="status"]').attributes('aria-live')).toBe(
            'polite',
        );

        await wrapper.get('form').trigger('submit');

        expect(button.attributes('aria-busy')).toBe('true');
        expect(wrapper.get('button[type="submit"]').text()).toContain(
            'Creating your backup',
        );
    });

    it('says it is working instead of claiming the file is ready', async () => {
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');

        expect(actionButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('Creating your database backup');
        expect(wrapper.text()).not.toContain('is in your downloads');
        expect(toast.success).not.toHaveBeenCalled();
    });

    it('confirms with the real file name once the browser reports the file', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');
        document.cookie = `${MARKER}=spoken-english-database-2026-12-01-09-00-00-1f4b.zip`;
        vi.advanceTimersByTime(400);
        await flushPromises();

        expect(toast.success).toHaveBeenCalledWith(
            'Your database backup is ready',
            expect.objectContaining({
                description:
                    'spoken-english-database-2026-12-01-09-00-00-1f4b.zip is in your downloads.',
            }),
        );
        expect(reload).toHaveBeenCalledWith({ only: ['last_backup_at'] });
        expect(wrapper.text()).toContain(
            'spoken-english-database-2026-12-01-09-00-00-1f4b.zip',
        );
        expect(actionButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('stops waiting honestly when no file is ever reported', async () => {
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');
        vi.advanceTimersByTime(121_000);
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'We could not confirm the database backup',
        );
        expect(toast.success).not.toHaveBeenCalled();
        expect(actionButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('shows the server reason for a run that stored nothing', () => {
        const wrapper = mountPanel({
            backupError:
                'We could not create a database backup, so nothing was saved. Try again.',
        });

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'We could not create the database backup',
        );
        expect(wrapper.text()).toContain('so nothing was saved');
        expect(wrapper.text()).not.toContain('is in your downloads');
    });
});
