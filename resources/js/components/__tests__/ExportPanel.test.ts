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

/**
 * The copy one collection carries for each combination of the two session
 * options. The panel must render exactly the variant the learner's checkboxes
 * ask for.
 */
const COLLECTION_COVERAGE = {
    none: {
        included: [
            'Every item in Vocabulary saved in a notebook, or in a finished, non-archived session — the items Collections shows.',
        ],
        omitted: [
            'The other three collections.',
            'Items from unfinished and archived sessions. Turn on either session option above to keep them.',
        ],
    },
    unfinished: {
        included: [
            'Every item in Vocabulary saved in a notebook, or in a finished, non-archived session — the items Collections shows.',
            'Items from unfinished sessions, marked Unfinished in the Session status column.',
        ],
        omitted: [
            'The other three collections.',
            'Items from archived sessions.',
        ],
    },
    archived: {
        included: [
            'Every item in Vocabulary saved in a notebook, or in a finished, non-archived session — the items Collections shows.',
            'Items from archived sessions, marked Yes in the Archived column.',
        ],
        omitted: [
            'The other three collections.',
            'Items from unfinished sessions.',
        ],
    },
    both: {
        included: [
            'Every item in Vocabulary saved in a notebook, or in a finished, non-archived session — the items Collections shows.',
            'Items from unfinished sessions, marked Unfinished in the Session status column.',
            'Items from archived sessions, marked Yes in the Archived column.',
        ],
        omitted: ['The other three collections.'],
    },
};

/** The scopes the server offers, in the order the screen shows them. */
const SCOPES = [
    {
        value: 'all_data',
        label: 'All my data',
        group: 'Full backup',
        supports_session_state_options: false,
        coverage: {
            none: {
                included: [
                    'Every notebook, with its topic, description and saved words, phrases and grammar notes.',
                    'Review history: every rated daily or quick sitting, with the item and the day.',
                    'Every saved custom review, its status and members.',
                ],
                omitted: [
                    'Your app settings, which are not part of your saved learning data.',
                ],
            },
        },
    },
    {
        value: 'sessions_only',
        label: 'Sessions only',
        group: 'Sessions',
        supports_session_state_options: false,
        coverage: {
            none: {
                included: [
                    'Every practice session, including unfinished and archived ones.',
                ],
                omitted: [
                    'Notebooks and the study state saved on them.',
                    'Review history and custom reviews.',
                ],
            },
        },
    },
    {
        value: 'vocabulary',
        label: 'Vocabulary',
        group: 'One collection',
        supports_session_state_options: true,
        coverage: COLLECTION_COVERAGE,
    },
    {
        value: 'phrases',
        label: 'Phrases',
        group: 'One collection',
        supports_session_state_options: true,
        coverage: COLLECTION_COVERAGE,
    },
    {
        value: 'grammar_notes',
        label: 'Grammar notes',
        group: 'One collection',
        supports_session_state_options: true,
        coverage: COLLECTION_COVERAGE,
    },
    {
        value: 'mistakes',
        label: 'My mistakes',
        group: 'One collection',
        supports_session_state_options: true,
        coverage: COLLECTION_COVERAGE,
    },
];

function mountPanel(
    overrides: Partial<{
        scopes: typeof SCOPES;
        lastExportAt: string | null;
        exportError: string | null;
        csrfToken: string;
    }> = {},
) {
    return mount(ExportPanel, {
        props: {
            scopes: SCOPES,
            lastExportAt: null,
            exportError: null,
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

/** One of the two independent session-state toggles. */
function toggle(
    wrapper: ReturnType<typeof mountPanel>,
    name: 'include_unfinished' | 'include_archived',
    checked = true,
) {
    return wrapper
        .get(`input[type="checkbox"][name="${name}"]`)
        .setValue(checked);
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

        expect(radios).toHaveLength(6);
        expect(radios.map((radio) => radio.attributes('value'))).toEqual([
            'all_data',
            'sessions_only',
            'vocabulary',
            'phrases',
            'grammar_notes',
            'mistakes',
        ]);
        expect((radios[0].element as HTMLInputElement).checked).toBe(true);
        expect(wrapper.text()).toContain('All my data');
        expect(wrapper.text()).toContain('Sessions only');
        expect(wrapper.text()).toContain('Vocabulary');
        expect(wrapper.text()).toContain('Phrases');
        expect(wrapper.text()).toContain('Grammar notes');
        expect(wrapper.text()).toContain('My mistakes');
    });

    it('groups the full checks apart from the four one-collection choices', () => {
        const wrapper = mountPanel();

        expect(wrapper.get('fieldset legend').text()).toBe('What to export');
        expect(
            wrapper.findAll('fieldset legend').map((legend) => legend.text()),
        ).toEqual([
            'What to export',
            'Full backup',
            'Sessions',
            'One collection',
        ]);
    });

    it('names one item as one choice so a learner cannot skip the question', () => {
        const wrapper = mountPanel();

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
            'Notebooks and the study state saved on them.',
        );
        expect(wrapper.text()).toContain('Review history and custom reviews.');
    });

    it('says an all-data file carries the notebooks, their study state and the practice history', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'all_data');

        expect(wrapper.text()).toContain('Every notebook, with its topic');
        expect(wrapper.text()).toContain('every rated daily or quick sitting');
        expect(wrapper.text()).toContain('Every saved custom review');
        expect(wrapper.text()).not.toContain('Notebooks are not included');
        expect(wrapper.text()).not.toContain(
            'Review history and custom reviews.',
        );
    });

    it('changes what it promises as the learner changes the choice', async () => {
        const wrapper = mountPanel();

        expect(wrapper.text()).toContain('Every notebook, with its topic');

        await chooseScope(wrapper, 'sessions_only');

        expect(wrapper.text()).not.toContain('Every notebook, with its topic');
    });

    it('shows this learner’s own last export rather than a backup date', () => {
        expect(
            mountPanel({ lastExportAt: '2026-12-01T09:00:00+00:00' }).text(),
        ).toContain('Last export:');
        expect(
            mountPanel({ lastExportAt: '2026-12-01T09:00:00+00:00' }).text(),
        ).not.toContain('Last backup');
    });

    it('says nothing has been downloaded yet when the learner has no export', () => {
        expect(mountPanel().text()).toContain('No export yet.');
    });
});

describe('the session-state options', () => {
    it('shows the two independent toggles only for a one-collection choice', async () => {
        const wrapper = mountPanel();

        expect(wrapper.find('input[name="include_unfinished"]').exists()).toBe(
            false,
        );

        await chooseScope(wrapper, 'vocabulary');

        expect(wrapper.find('input[name="include_unfinished"]').exists()).toBe(
            true,
        );
        expect(wrapper.find('input[name="include_archived"]').exists()).toBe(
            true,
        );

        await chooseScope(wrapper, 'all_data');

        expect(wrapper.find('input[name="include_unfinished"]').exists()).toBe(
            false,
        );
    });

    it('starts with both sessions states left out, matching Collections', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'vocabulary');

        const unfinished = wrapper.get('input[name="include_unfinished"]')
            .element as HTMLInputElement;
        const archived = wrapper.get('input[name="include_archived"]')
            .element as HTMLInputElement;

        expect(unfinished.checked).toBe(false);
        expect(archived.checked).toBe(false);
        expect(wrapper.text()).toContain(
            'Items from unfinished and archived sessions.',
        );
    });

    it('asks for unfinished sessions without pulling in archived ones', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'vocabulary');
        await toggle(wrapper, 'include_unfinished');

        expect(wrapper.text()).toContain(
            'Items from unfinished sessions, marked Unfinished',
        );
        expect(wrapper.text()).toContain('Items from archived sessions.');
        expect(wrapper.text()).not.toContain(
            'Items from unfinished sessions, marked Unfinished in the Session status column. Items',
        );
    });

    it('asks for archived sessions without pulling in unfinished ones', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'vocabulary');
        await toggle(wrapper, 'include_archived');

        expect(wrapper.text()).toContain(
            'Items from archived sessions, marked Yes in the Archived column.',
        );
        expect(wrapper.text()).toContain('Items from unfinished sessions.');
        expect(wrapper.text()).not.toContain(
            'marked Unfinished in the Session status column.',
        );
    });

    it('carries both states when the learner turns both on', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'vocabulary');
        await toggle(wrapper, 'include_unfinished');
        await toggle(wrapper, 'include_archived');

        expect(wrapper.text()).toContain(
            'marked Unfinished in the Session status column.',
        );
        expect(wrapper.text()).toContain('marked Yes in the Archived column.');
        expect(wrapper.text()).not.toContain(
            'Items from unfinished and archived sessions.',
        );
    });

    it('sends a toggle only when it is on', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'vocabulary');

        const form = wrapper.get('form').element as HTMLFormElement;

        expect(new FormData(form).get('scope')).toBe('vocabulary');
        expect(new FormData(form).get('include_unfinished')).toBeNull();
        expect(new FormData(form).get('include_archived')).toBeNull();

        await toggle(wrapper, 'include_unfinished');

        expect(new FormData(form).get('include_unfinished')).toBe('1');
        expect(new FormData(form).get('include_archived')).toBeNull();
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

        await chooseScope(wrapper, 'mistakes');

        const chosen = wrapper
            .findAll('input[type="radio"]')
            .find((radio) => (radio.element as HTMLInputElement).checked);

        expect(chosen?.attributes('value')).toBe('mistakes');
    });

    it('keeps the chosen scope in the form once the download starts', async () => {
        const wrapper = mountPanel();

        await chooseScope(wrapper, 'vocabulary');
        await toggle(wrapper, 'include_unfinished');

        const form = wrapper.get('form').element as HTMLFormElement;

        // The browser serialises the form while the panel already shows its
        // working state. Disabling the inputs here would drop every field the
        // server needs, so the submit must keep the body intact.
        await wrapper.get('form').trigger('submit');

        const body = new FormData(form);

        expect(body.get('scope')).toBe('vocabulary');
        expect(body.get('include_unfinished')).toBe('1');
    });

    it('says it is working instead of claiming the file is ready', async () => {
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');

        expect(downloadButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('Preparing your file');
        expect(wrapper.text()).not.toContain('is in your downloads');
    });

    it('confirms with the real file name once the browser reports the file', async () => {
        const reload = vi.spyOn(router, 'reload').mockImplementation(() => {});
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
        // The date shown afterwards is the one the server just recorded.
        expect(reload).toHaveBeenCalledWith({ only: ['last_export_at'] });
        expect(downloadButton(wrapper).attributes('disabled')).toBeUndefined();
        // The same confirmation is announced in the page, not only in a toast.
        expect(wrapper.get('[role="status"]').text()).toContain(
            'is in your downloads',
        );
    });

    it('stops waiting honestly when no file is ever reported', async () => {
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');
        vi.advanceTimersByTime(121_000);
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'We could not confirm the download',
        );
        expect(wrapper.get('[role="status"]').text()).toContain(
            'We could not confirm the download',
        );
        expect(toast.success).not.toHaveBeenCalled();
        expect(downloadButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('offers a Try again action inside the failure alert', async () => {
        const wrapper = mountPanel();

        await wrapper.get('form').trigger('submit');
        vi.advanceTimersByTime(121_000);
        await flushPromises();

        const alert = wrapper.get('[role="alert"]');
        const retry = alert.get('button');

        expect(retry.text()).toBe('Try again');
        expect(retry.attributes('type')).toBe('submit');

        // A fresh attempt clears the stale failure and says it is working again.
        await wrapper.get('form').trigger('submit');

        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Preparing your file');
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
