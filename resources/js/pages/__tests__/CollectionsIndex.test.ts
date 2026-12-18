import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { router } from '@inertiajs/vue3';
import CollectionItemPanel from '@/components/CollectionItemPanel.vue';
import Index from '@/pages/collections/Index.vue';
import { defaultCollectionFilters } from '@/lib/collection-filters';
import { collectionUrl } from '@/lib/collection-query';
import {
    markCollectionRestore,
    saveCollectionSnapshot,
} from '@/lib/collections';
import { index as collectionsIndex } from '@/routes/collections';
import type {
    CollectionFilters,
    CollectionItem,
    CollectionItemsPage,
    CollectionMistakeItem,
    CollectionNoteItem,
    CollectionPage,
    CollectionTabData,
} from '@/types';

const tabs: CollectionTabData[] = [
    { key: 'vocabulary', label: 'Vocabulary', count: 1 },
    { key: 'phrases', label: 'Phrases', count: 4 },
    { key: 'grammar', label: 'Grammar notes', count: 2 },
    { key: 'mistakes', label: 'My mistakes', count: 3 },
];

function mistakeItem(
    overrides: Partial<CollectionMistakeItem> = {},
): CollectionMistakeItem {
    return {
        key: 'mistake-agree',
        title: 'I am agree',
        correction: 'I agree',
        correction_html: '',
        reason: 'Verb tense',
        latest_date: '2026-10-19T10:14:55.000000Z',
        seen_count: 2,
        worth_practicing: false,
        needs_attention: false,
        attention_reason: null,
        source: 'session',
        notebook: null,
        rows: [],
        starred: false,
        status: null,
        has_notes: false,
        appearances: [],
        ...overrides,
    };
}

function item(overrides: Partial<CollectionItem> = {}): CollectionItem {
    return {
        key: 'soup',
        title: 'soup',
        meaning: 'a liquid food',
        example: 'I want a soup.',
        example_html: '',
        latest_date: '2026-10-19T10:14:55.000000Z',
        seen_count: 1,
        needs_attention: false,
        attention_reason: null,
        session_id: 1,
        session_date: '2026-10-19T10:14:55.000000Z',
        topic: 'Ordering at a restaurant',
        question_position: 1,
        source: 'session',
        notebook: null,
        rows: [],
        starred: false,
        status: null,
        has_notes: false,
        appearances: [],
        ...overrides,
    };
}

function noteItem(
    overrides: Partial<CollectionNoteItem> = {},
): CollectionNoteItem {
    return {
        key: 'note-7',
        text: 'Use the past tense here.',
        preview: 'Use the past tense here.',
        html: '<p>Use the <strong>past tense</strong> here.</p>',
        latest_date: '2026-10-19T10:14:55.000000Z',
        session_id: 1,
        session_date: '2026-10-19T10:14:55.000000Z',
        topic: 'Ordering at a restaurant',
        question_position: 1,
        entry_id: null,
        entry_position: 0,
        source: 'session',
        notebook: null,
        starred: false,
        status: null,
        has_notes: false,
        ...overrides,
    };
}

function filters(
    overrides: Partial<CollectionFilters> = {},
): CollectionFilters {
    return {
        ...defaultCollectionFilters('vocabulary'),
        ...overrides,
    };
}

function pageProps(overrides: Partial<CollectionPage> = {}): CollectionPage {
    const items = overrides.items ?? [item()];
    const allTotal = overrides.all_total ?? items.length;

    return {
        tab: 'vocabulary',
        tabs,
        items,
        next_cursor: null,
        has_more: false,
        total: items.length,
        all_total: allTotal,
        attention_count: 0,
        topic_options: [],
        filters: filters(),
        has_finished_sessions: true,
        has_sources: true,
        open_item: null,
        open_item_missing: false,
        ...overrides,
    };
}

let mounted: VueWrapper | undefined;

function mountPage(overrides: Partial<CollectionPage> = {}): VueWrapper {
    mounted = mount(Index, {
        attachTo: document.body,
        props: pageProps(overrides),
    });

    return mounted;
}

function tab(label: string) {
    return mounted
        ?.findAll('[role="tab"]')
        .find((trigger) => trigger.text().includes(label));
}

function stubFetch(page: CollectionItemsPage): void {
    vi.stubGlobal(
        'fetch',
        vi.fn(
            async () =>
                new Response(JSON.stringify(page), {
                    status: 200,
                    headers: { 'Content-Type': 'application/json' },
                }),
        ),
    );
}

beforeEach(() => {
    window.sessionStorage.clear();
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    vi.useRealTimers();
    window.sessionStorage.clear();
    window.history.replaceState(null, '', '/');
});

describe('the Collections page', () => {
    it('lists the gathered words under the four tabs', () => {
        mountPage();

        expect(mounted?.text()).toContain('Vocabulary');
        expect(mounted?.text()).toContain('Phrases');
        expect(mounted?.text()).toContain('Grammar notes');
        expect(mounted?.text()).toContain('My mistakes');
        expect(mounted?.text()).toContain('soup');
        expect(mounted?.text()).toContain('a liquid food');
    });

    it('shows where a notebook word came from and the day it was added', () => {
        mountPage({
            items: [
                item({
                    source: 'notebook',
                    notebook: { id: 5, name: 'Kitchen', topic: 'Food' },
                    session_id: null,
                    session_date: null,
                    question_position: null,
                    seen_count: null,
                }),
            ],
            total: 1,
        });

        expect(mounted?.text()).toContain('Kitchen');
        expect(mounted?.text()).toContain('Added');
        expect(mounted?.text()).not.toContain('Seen 0 times');
    });

    it('offers a notebook picker only once a notebook can be chosen', () => {
        mountPage();

        const pickers = [
            ...document.querySelectorAll<HTMLButtonElement>(
                '[id$="-notebook-filter"]',
            ),
        ];

        expect(pickers.length).toBeGreaterThan(0);
        expect(pickers.every((picker) => picker.disabled)).toBe(true);

        mounted?.unmount();
        mountPage({
            notebook_options: [{ id: 5, name: 'Kitchen', count: 3 }],
        });

        const enabled = [
            ...document.querySelectorAll<HTMLButtonElement>(
                '[id$="-notebook-filter"]',
            ),
        ];

        expect(enabled.every((picker) => !picker.disabled)).toBe(true);
    });

    it('offers the notebook picker inside the phone filter sheet', async () => {
        mountPage({
            notebook_options: [{ id: 5, name: 'Kitchen', count: 3 }],
        });

        await mounted?.find('#collection-filters-button').trigger('click');
        await nextTick();
        await flushPromises();

        const picker = document.querySelector<HTMLButtonElement>(
            '#collection-mobile-notebook-filter',
        );

        expect(picker).not.toBeNull();
        expect(picker?.disabled).toBe(false);
    });

    it('opens a notebook note and links back to its notebook', async () => {
        const chosen = noteItem({
            source: 'notebook',
            session_id: null,
            session_date: null,
            question_position: null,
            notebook: { id: 5, name: 'Kitchen', topic: 'Food' },
        });

        mountPage({
            tab: 'grammar',
            items: [chosen],
            total: 1,
            open_item: chosen,
        });
        await flushPromises();
        await flushPromises();

        expect(document.body.textContent).toContain('From notebook');
        expect(document.body.textContent).toContain('Kitchen');

        const open = [...document.querySelectorAll('a')].find((anchor) =>
            anchor.textContent?.includes('Open notebook'),
        );

        expect(open?.getAttribute('href')).toContain('/notebooks/5?');
        expect(open?.getAttribute('href')).toContain('type=grammar_note');
    });

    it('reads every collection count on its tab', () => {
        mountPage();

        const triggers = mounted?.findAll('[role="tab"]') ?? [];

        expect(triggers.find((t) => t.text().includes('Phrases'))?.text()).toBe(
            'Phrases (4)',
        );
        expect(
            triggers.find((t) => t.text().includes('Vocabulary'))?.text(),
        ).toBe('Vocabulary (1)');
        expect(triggers.find((t) => t.text().includes('Grammar'))?.text()).toBe(
            'Grammar notes (2)',
        );
        expect(
            triggers.find((t) => t.text().includes('My mistakes'))?.text(),
        ).toBe('My mistakes (3)');
    });

    it('names a tab for screen readers with its item count', async () => {
        vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage();

        const phrases = mounted
            ?.findAll('[role="tab"]')
            .find((t) => t.text().includes('Phrases'));

        await phrases?.trigger('mouseenter');
        await phrases?.trigger('focus');

        expect(
            document
                .querySelector('[role="tab"][aria-label*="Phrases"]')
                ?.getAttribute('aria-label'),
        ).toBe('Phrases, 4 phrases');
    });

    it('asks the server for another tab and keeps the page in place', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage();

        await tab('Phrases')?.trigger('focus');

        expect(get).toHaveBeenCalledWith(
            collectionUrl('phrases'),
            {},
            expect.objectContaining({
                preserveState: true,
                preserveScroll: false,
            }),
        );
    });

    it('welcomes the mistakes tab with its intro and friendly empty state', async () => {
        mountPage({
            tab: 'mistakes',
            items: [],
            total: 0,
            has_finished_sessions: true,
        });

        expect(mounted?.text()).toContain(
            'These are the mistakes you see most often.',
        );
        expect(mounted?.text()).toContain('Nothing here yet');
        expect(mounted?.text()).toContain(
            'Mistakes you save in finished sessions will appear here',
        );
        expect(mounted?.text()).not.toContain('on their way');
    });

    it('names the mistakes tab for screen readers with its mistake count', async () => {
        vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage();

        await tab('My mistakes')?.trigger('focus');
        await tab('My mistakes')?.trigger('mouseenter');

        expect(
            document
                .querySelector('[role="tab"][aria-label*="My mistakes"]')
                ?.getAttribute('aria-label'),
        ).toBe('My mistakes, 3 mistakes');
    });

    it('opens a mistake in its own panel', async () => {
        mountPage({
            tab: 'mistakes',
            items: [mistakeItem()],
            total: 1,
            open_item: mistakeItem(),
        });
        await flushPromises();
        await flushPromises();

        expect(document.body.textContent).toContain(
            'Everything about this mistake',
        );
        expect(document.body.textContent).toContain('What I said');
        expect(document.body.textContent).toContain('I am agree');
        expect(document.body.textContent).toContain('I agree');
    });

    it('opens a word in the address and asks for its panel', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage();

        const word = mounted
            ?.findAll('button')
            .find((button) => button.text() === 'soup');

        await word?.trigger('click');

        expect(get).toHaveBeenCalledWith(
            collectionUrl('vocabulary', 'soup'),
            {},
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );
    });

    it('says calmly when an item named in the address is gone', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage({ open_item_missing: true });

        expect(mounted?.text()).toContain('That word is no longer here');

        const dismiss = mounted
            ?.findAll('button')
            .find((button) => button.text().includes('Dismiss'));

        await dismiss?.trigger('click');

        expect(mounted?.text()).not.toContain('That word is no longer here');
        expect(get).toHaveBeenCalledWith(
            collectionUrl('vocabulary'),
            {},
            expect.objectContaining({ replace: true }),
        );
    });

    it('shows the opened word in its panel', async () => {
        mountPage({ open_item: item() });
        await flushPromises();

        expect(document.body.textContent).toContain(
            'Everything you saved for this word',
        );
    });

    it('lists grammar notes as their own items and opens one as a note', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage({
            tab: 'grammar',
            items: [
                noteItem(),
                noteItem({ key: 'note-9', preview: 'Second note preview.' }),
            ],
            total: 2,
        });
        await flushPromises();

        // Every item keeps its own voice: no merging, no "seen N times".
        expect(mounted?.text()).toContain('Use the past tense here.');
        expect(mounted?.text()).toContain('Second note preview.');
        expect(mounted?.text()).not.toContain('Seen');

        const noteRow = mounted
            ?.findAll('button')
            .find((button) =>
                button.element.textContent?.trim().startsWith('Use the'),
            );

        await noteRow?.trigger('click');

        expect(get.mock.calls[0]?.[0]).toBe(collectionUrl('grammar', 'note-7'));

        await mounted?.setProps(pageProps({ open_item: noteItem() }));
        await flushPromises();

        expect(document.body.textContent).toContain('Grammar note');
        expect(document.body.textContent).toContain(
            'Everything this note says, as you saved it in its session or notebook.',
        );
        expect(document.body.textContent).toContain('Seen in');
    });

    it('puts search first and says how many match out of the whole collection', () => {
        mountPage({
            items: [item()],
            total: 1,
            all_total: 3,
            filters: filters({ q: 'soup' }),
        });

        expect(
            mounted?.find('#collection-search').attributes('placeholder'),
        ).toBe('Search this collection');
        expect(mounted?.text()).toContain('1 of 3 words');
        expect(mounted?.text()).toContain('Filters');
    });

    it('searches with a replace so the Back button keeps the list address', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage();

        const input = mounted?.find('#collection-search');

        await input?.setValue('soup');
        await input?.trigger('keydown.enter');

        expect(get).toHaveBeenCalledWith(
            collectionUrl('vocabulary', null, filters({ q: 'soup' })),
            {},
            expect.objectContaining({ replace: true }),
        );
    });

    it('does not ask the server for a search too short to find anything', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage();

        const input = mounted?.find('#collection-search');

        await input?.setValue('s');
        await input?.trigger('keydown.enter');

        expect(get).not.toHaveBeenCalled();
    });

    it('clears an earlier search when only one letter is left', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage({ filters: filters({ q: 'coffee' }) });

        const input = mounted?.find('#collection-search');

        await input?.setValue('s');
        await input?.trigger('keydown.enter');

        expect(get.mock.calls[0]?.[0]).toBe(
            collectionUrl('vocabulary', null, filters({ q: '' })),
        );
    });

    it('shows the search text as an applied filter', () => {
        mountPage({
            items: [],
            filters: filters({ q: 'soup' }),
        });

        expect(mounted?.text()).toContain('Search: soup');
    });

    it('clears the search without clearing the filters', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage({
            items: [],
            total: 0,
            all_total: 3,
            filters: filters({ q: 'soup', starred: true }),
        });

        const clearSearch = mounted
            ?.findAll('button')
            .find((button) => button.text().includes('Clear search'));

        await clearSearch?.trigger('click');

        expect(get.mock.calls[0]?.[0]).toBe(
            collectionUrl('vocabulary', null, filters({ starred: true })),
        );
    });

    it('clears the filters and search together', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage({
            items: [],
            total: 0,
            all_total: 3,
            filters: filters({ q: 'soup', starred: true }),
        });

        const clearFilters = mounted
            ?.findAll('button')
            .find((button) => button.text().includes('Clear filters'));

        await clearFilters?.trigger('click');

        expect(get.mock.calls[0]?.[0]).toBe(
            collectionUrl('vocabulary', null, filters()),
        );
        expect(
            mounted?.find<HTMLInputElement>('#collection-search').element.value,
        ).toBe('');
    });

    it('shows how many need attention and narrows to them', async () => {
        const get = vi.spyOn(router, 'get').mockImplementation(() => {});
        mountPage({
            attention_count: 2,
            all_total: 5,
            total: 5,
        });

        const attention = mounted
            ?.findAll('button')
            .find((button) => button.text().includes('2 need attention'));

        expect(attention?.attributes('aria-pressed')).toBe('false');

        await attention?.trigger('click');

        expect(get.mock.calls[0]?.[0]).toBe(
            collectionUrl('vocabulary', null, filters({ attention: true })),
        );
    });

    it('takes an unstarred item out of a starred filter at once and says so', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(
                async () =>
                    new Response(
                        JSON.stringify({
                            mark: {
                                starred: false,
                                status: null,
                                has_notes: false,
                                notes_version: 0,
                                notes_html: '',
                            },
                        }),
                        {
                            status: 200,
                            headers: { 'Content-Type': 'application/json' },
                        },
                    ),
            ),
        );

        mountPage({
            items: [item({ starred: true })],
            total: 1,
            all_total: 1,
            filters: filters({ starred: true }),
        });

        const star = mounted
            ?.findAll('button')
            .find((button) =>
                button.attributes('aria-label')?.startsWith('Unstar the'),
            );

        await star?.trigger('click');
        await flushPromises();

        expect(mounted?.findAll('[data-collection-open]')).toHaveLength(0);
        expect(mounted?.text()).toContain('0 of 1 word');
        expect(mounted?.find('p[aria-live="polite"]').text()).toContain(
            'no longer matches the filters',
        );
        expect(document.activeElement?.id).toBe('collection-search');
    });

    it('waits for the panel to close before taking its mark into the list', async () => {
        vi.spyOn(router, 'get').mockImplementation(() => {});

        mountPage({
            items: [item({ starred: true })],
            total: 1,
            all_total: 1,
            filters: filters({ starred: true }),
            open_item: item({ starred: true }),
        });

        const panel = mounted?.findComponent(CollectionItemPanel);

        panel?.vm.$emit('mark-saved', item({ starred: true }), {
            starred: false,
            status: null,
            has_notes: false,
            notes_version: 0,
            notes_html: '',
        });
        await nextTick();

        // The panel is still open, so the list has not moved underneath it.
        expect(mounted?.text()).toContain('soup');

        panel?.vm.$emit('close');
        await flushPromises();

        expect(mounted?.findAll('[data-collection-open]')).toHaveLength(0);
        expect(mounted?.find('p[aria-live="polite"]').text()).toContain(
            'no longer matches the filters',
        );
    });
});

describe('coming back to the Collections page', () => {
    it('puts the remembered list, item and scroll position back', async () => {
        const saved = item({ key: 'zest', title: 'zest' });

        window.history.replaceState(
            null,
            '',
            '/collections?tab=vocabulary&item=zest',
        );

        saveCollectionSnapshot({
            tab: 'vocabulary',
            items: [item(), saved],
            nextCursor: null,
            hasMore: false,
            total: 2,
            openItemKey: 'zest',
            scrollY: 320,
            savedAt: Date.now(),
        });
        markCollectionRestore();

        stubFetch({
            items: [item(), saved],
            next_cursor: null,
            has_more: false,
            total: 2,
        });

        const scrollTo = vi
            .spyOn(window, 'scrollTo')
            .mockImplementation(() => {});

        mountPage({ items: [], total: 0 });
        await flushPromises();
        await nextTick();

        expect(mounted?.text()).toContain('zest');
        expect(document.body.textContent).toContain(
            'Everything you saved for this word',
        );
        expect(scrollTo).toHaveBeenCalledWith(0, 320);
    });

    it('remembers the list for the next visit when the page is left', async () => {
        mountPage();
        mounted?.unmount();
        mounted = undefined;

        const stored = JSON.parse(
            window.sessionStorage.getItem('collections:snapshot') ?? '{}',
        );

        expect(stored.tab).toBe('vocabulary');
        expect(stored.items[0].key).toBe('soup');
        expect(typeof stored.savedAt).toBe('number');
    });

    it('follows the tab a browser Back restored from history', async () => {
        const on = vi.spyOn(router, 'on');
        mountPage();

        const navigate = on.mock.calls.find(
            ([event]) => event === 'navigate',
        )?.[1] as ((event: unknown) => void) | undefined;

        navigate?.({
            detail: {
                type: 'history',
                page: {
                    url: collectionsIndex.url({ query: { tab: 'phrases' } }),
                    props: pageProps({
                        tab: 'phrases',
                        items: [],
                        total: 0,
                    }),
                },
            },
        });

        await nextTick();

        expect(mounted?.text()).toContain('No phrases yet');
    });
});
