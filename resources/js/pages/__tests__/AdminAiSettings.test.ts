import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { router } from '@inertiajs/vue3';
import AiSettings from '@/pages/admin/AiSettings.vue';

const inertia = vi.hoisted(() => ({
    flash: {} as { success?: string | null; error?: string | null },
}));

vi.mock('vue-sonner', () => ({
    toast: { success: vi.fn(), error: vi.fn() },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { name: 'Head', render: () => null },
    usePage: () => ({
        props: {
            flash: inertia.flash,
            errors: {},
        },
    }),
}));

function defaultProps() {
    return {
        features: [
            {
                feature: 'tutor',
                label: 'Tutor',
                setting: {
                    provider: 'openai',
                    model: 'gpt-4o',
                    max_tokens: 1024,
                    temperature: 0.7,
                },
                topic_count: null,
            },
        ],
        models: [
            {
                key: 'openai:gpt-4o',
                provider: 'openai',
                model: 'gpt-4o',
                display_name: 'GPT-4o',
                active: true,
                used_by: ['Tutor'],
                latest: {
                    id: 1,
                    provider: 'openai',
                    model: 'gpt-4o',
                    display_name: 'GPT-4o',
                    input_rate: '2.50',
                    output_rate: '10.00',
                    cached_input_rate: null,
                    is_active: true,
                    effective_from: '2026-01-01',
                },
                history: [],
            },
        ],
        selectable: [
            {
                provider: 'openai',
                model: 'gpt-4o',
                label: 'GPT-4o',
            },
        ],
        providers: ['openai'],
        avatar: {
            default: 'classic',
            options: [
                { value: 'classic', label: 'Classic' },
                { value: 'friendly', label: 'Friendly' },
            ],
        },
        status: null,
    };
}

interface TestVisit {
    method: string;
    prefetch: boolean;
    only: string[];
}

type BeforeHandler = (event: {
    detail: { visit: TestVisit };
}) => boolean | void;

let beforeHandler: BeforeHandler | undefined;

function beforeEvent(overrides: Partial<TestVisit> = {}) {
    return {
        detail: {
            visit: {
                method: 'get',
                prefetch: false,
                only: [],
                ...overrides,
            },
        },
    } as never;
}

let wrapper: ReturnType<typeof mount> | undefined;

function mountPage(props = defaultProps()) {
    wrapper = mount(AiSettings, { props, attachTo: document.body });

    return wrapper;
}

beforeEach(() => {
    inertia.flash = {};
    beforeHandler = undefined;
    vi.spyOn(router, 'on').mockImplementation((eventName, callback) => {
        if (eventName === 'before') {
            beforeHandler = callback as never;
        }

        return () => {};
    });
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
    document.body.innerHTML = '';
    vi.restoreAllMocks();
});

describe('admin AI settings unsaved changes guard', () => {
    it('lets navigation continue when there are no unsaved edits', () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(true);
        mountPage();

        expect(beforeHandler!(beforeEvent())).toBeUndefined();
        expect(confirmSpy).not.toHaveBeenCalled();
    });

    it('warns and cancels navigation away from unsaved feature edits', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
        const page = mountPage();

        await page.find('#max-tokens-tutor').setValue('2048');

        expect(beforeHandler!(beforeEvent())).toBe(false);
        expect(confirmSpy).toHaveBeenCalledWith(
            'You have unsaved changes. Leave this page?',
        );
    });

    it('warns and cancels navigation away from unsaved avatar default edits', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
        const page = mountPage();

        await page.find('#avatar-default').setValue('friendly');

        expect(beforeHandler!(beforeEvent())).toBe(false);
        expect(confirmSpy).toHaveBeenCalledWith(
            'You have unsaved changes. Leave this page?',
        );
    });

    it('does not warn after reverting an edit back to its saved value', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
        const page = mountPage();

        await page.find('#max-tokens-tutor').setValue('2048');
        await page.find('#max-tokens-tutor').setValue('1024');

        expect(beforeHandler!(beforeEvent())).toBeUndefined();
        expect(confirmSpy).not.toHaveBeenCalled();
    });

    it('does not warn for the page own save requests', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(true);
        const page = mountPage();

        await page.find('#max-tokens-tutor').setValue('2048');

        expect(beforeHandler!(beforeEvent({ method: 'put' }))).toBeUndefined();
        expect(beforeHandler!(beforeEvent({ method: 'post' }))).toBeUndefined();
        expect(beforeHandler!(beforeEvent({ prefetch: true }))).toBeUndefined();
        expect(confirmSpy).not.toHaveBeenCalled();
    });

    it('warns on browser back with unsaved edits and stays on the page', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
        const pushStateSpy = vi.spyOn(window.history, 'pushState');
        const page = mountPage();

        await page.find('#max-tokens-tutor').setValue('2048');

        const downstreamListener = vi.fn();
        window.addEventListener('popstate', downstreamListener);
        window.dispatchEvent(new PopStateEvent('popstate', { state: null }));
        window.removeEventListener('popstate', downstreamListener);
        await nextTick();

        expect(confirmSpy).toHaveBeenCalledWith(
            'You have unsaved changes. Leave this page?',
        );
        expect(pushStateSpy).toHaveBeenCalled();
        expect(downstreamListener).not.toHaveBeenCalled();
    });

    it('warns on a full page exit with unsaved edits', async () => {
        const page = mountPage();

        await page.find('#max-tokens-tutor').setValue('2048');

        const event = new Event('beforeunload', { cancelable: true });
        window.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
    });
});
