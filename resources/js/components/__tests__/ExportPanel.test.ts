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
import ExportPanel from '@/components/ExportPanel.vue';

vi.mock('vue-sonner', () => ({
    toast: { success: vi.fn(), error: vi.fn() },
}));

const MARKER = 'session_export_done';

/** The scopes the server offers, in the order the screen shows them. */
const SCOPES = [
    { value: 'all_data', label: 'All my data' },
    { value: 'sessions_only', label: 'Sessions only' },
];

function mountPanel(
    overrides: Partial<{
        lastBackupAt: string | null;
        scopes: typeof SCOPES;
        csrfToken: string;
    }> = {},
) {
    return mount(ExportPanel, {
        props: {
            lastBackupAt: null,
            scopes: SCOPES,
            csrfToken: 'test-token',
            ...overrides,
        },
    });
}

function downloadButton(wrapper: ReturnType<typeof mountPanel>) {
    return wrapper.get('button[type="submit"]');
}

/** The learner's choice of how much one file covers. */
function chooseScope(wrapper: ReturnType<typeof mountPanel>, value: string) {
    return wrapper.get(`input[type="radio"][value="${value}"]`).setValue(true);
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
    it('offers exactly the scopes the download accepts, with the first chosen', () => {
        const wrapper = mountPanel();
        const radios = wrapper.findAll('input[type="radio"]');

        expect(radios).toHaveLength(2);
        expect(radios.map((radio) => radio.attributes('value'))).toEqual([
            'all_data',
            'sessions_only',
        ]);
        expect((radios[0].element as HTMLInputElement).checked).toBe(true);
        expect(wrapper.text()).toContain('All my data');
        expect(wrapper.text()).toContain('Sessions only');
    });

    it('names one item as one choice so a learner cannot skip the question', () => {
        const wrapper = mountPanel();

        expect(wrapper.get('fieldset legend').text()).toBe('What to export');
        expect(
            wrapper
                .findAll('input[type="radio"]')
                .every((radio) => radio.attributes('name') === 'scope'),
        ).toBe(true);
    });

    it('says a sessions-only file leaves the notebooks out', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'sessions_only');

        expect(wrapper.text()).toContain(
            'Notebooks and the study state saved on them are not included.',
        );
        expect(wrapper.text()).toContain(
            'Review history and custom reviews are not included',
        );
    });

    it('says an all-data file carries the notebooks, their study state and the practice history', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'all_data');

        expect(wrapper.text()).toContain('Every notebook, with its topic');
        expect(wrapper.text()).toContain('Every sitting you rated');
        expect(wrapper.text()).toContain('Every custom review you saved');
        expect(wrapper.text()).not.toContain('Notebooks are not included');
        expect(wrapper.text()).not.toContain(
            'Review history and custom reviews are not included',
        );
    });

    it('changes what it promises as the learner changes the choice', async () => {
        const wrapper = mountPanel();

        expect(wrapper.text()).toContain('Every notebook, with its topic');

        await chooseScope(wrapper, 'sessions_only');

        expect(wrapper.text()).not.toContain('Every notebook, with its topic');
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

    it('carries the chosen scope with the download', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'sessions_only');

        const chosen = wrapper
            .findAll('input[type="radio"]')
            .find((radio) => (radio.element as HTMLInputElement).checked);

        expect(chosen?.attributes('value')).toBe('sessions_only');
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
        document.cookie = `${MARKER}=spoken-english-all-data-2026-12-01.xlsx`;
        vi.advanceTimersByTime(400);
        await flushPromises();

        expect(toast.success).toHaveBeenCalledWith(
            'Your export is ready',
            expect.objectContaining({
                description:
                    'spoken-english-all-data-2026-12-01.xlsx is in your downloads.',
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

describe('the copy about long text', () => {
    it('promises long text continues instead of asking the learner to trim it', () => {
        const text = mountPanel().text();

        expect(text).toContain('continues on the rows below');
        expect(text).not.toContain('too long');
        expect(text).not.toContain('Shorten');
    });
});
