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
import SessionExportPanel from '@/components/SessionExportPanel.vue';

vi.mock('vue-sonner', () => ({
    toast: { success: vi.fn(), error: vi.fn() },
}));

const MARKER = 'session_export_done';

function mountPanel(
    overrides: Partial<{
        lastBackupAt: string | null;
        errorMessage: string | null;
        csrfToken: string;
    }> = {},
) {
    return mount(SessionExportPanel, {
        props: {
            lastBackupAt: null,
            errorMessage: null,
            csrfToken: 'test-token',
            ...overrides,
        },
    });
}

function downloadButton(wrapper: ReturnType<typeof mountPanel>) {
    return wrapper.get('button[type="submit"]');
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

/**
 * The real marker arrives scoped to /settings/export, which a test page at `/`
 * never reads, so the tests leave it at the default path and clear both.
 */
function clearMarkerCookie(): void {
    document.cookie = `${MARKER}=; max-age=0`;
    document.cookie = `${MARKER}=; path=/settings/export; max-age=0`;
}

describe('what the panel promises', () => {
    it('says the export is sessions only and names what is left out', () => {
        const text = mountPanel().text();

        expect(text).toContain('Sessions only');
        expect(text).toContain('Notebooks are not included');
        expect(text).toContain(
            'Review history and custom reviews are not included',
        );
    });

    it('refuses to show a backup date before the first real backup', () => {
        const wrapper = mountPanel();

        expect(wrapper.text()).toContain('No backup yet.');
        expect(wrapper.text()).not.toContain('Last backup');
    });

    it('shows the date the server recorded', () => {
        const text = mountPanel({
            lastBackupAt: '2025-03-04T09:00:00+00:00',
        }).text();

        expect(text).toContain('Last backup');
        expect(text).toContain('2025');
    });
});

describe('the download action', () => {
    it('posts a real form to the export route with the session token', () => {
        const wrapper = mountPanel();
        const form = wrapper.get('form');

        expect(form.attributes('method')).toBe('post');
        expect(form.attributes('action')).toBe('/settings/export/download');
        expect(wrapper.get('input[name="_token"]').attributes('value')).toBe(
            'test-token',
        );
        expect(downloadButton(wrapper).text()).toContain('Download');
    });

    it('says it is working instead of claiming the file is ready', async () => {
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');

        expect(downloadButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('Preparing your file');
        expect(wrapper.text()).not.toContain('is in your downloads');
    });

    it('confirms with the real file name once the browser reports the file', async () => {
        const reload = vi
            .spyOn(router, 'reload')
            .mockImplementation(() => undefined);
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');
        document.cookie = `${MARKER}=spoken-english-sessions-2026-12-01.xlsx`;
        vi.advanceTimersByTime(400);
        await flushPromises();

        expect(toast.success).toHaveBeenCalledWith(
            'Your export is ready',
            expect.objectContaining({
                description:
                    'spoken-english-sessions-2026-12-01.xlsx is in your downloads.',
            }),
        );
        expect(reload).toHaveBeenCalledWith({ only: ['last_backup_at'] });
        expect(downloadButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('stops waiting honestly when no file is ever reported', async () => {
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');
        vi.advanceTimersByTime(121_000);
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'We could not confirm the download',
        );
        expect(toast.success).not.toHaveBeenCalled();
        expect(downloadButton(wrapper).attributes('disabled')).toBeUndefined();
    });
});

describe('a download the server refused', () => {
    it('shows the reason and offers a retry without a success note', () => {
        const wrapper = mountPanel({
            errorMessage:
                'Your Answer is 40000 characters, which is too long for one spreadsheet cell.',
        });

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'The file was not created',
        );
        expect(wrapper.get('[role="alert"]').text()).toContain(
            'too long for one spreadsheet cell',
        );
        expect(downloadButton(wrapper).text()).toContain(
            'Try the download again',
        );
        expect(wrapper.text()).not.toContain('is in your downloads');
    });
});
