import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { toast } from 'vue-sonner';
import RecoveryCodesDialog from '@/components/RecoveryCodesDialog.vue';

vi.mock('vue-sonner', () => ({
    toast: { success: vi.fn(), error: vi.fn() },
}));

const CODES = ['ABCDE-FGHIJ', 'KLMNO-PQRST', 'UVWXY-ZABCD'];

let mounted: VueWrapper | undefined;
let writeText: ReturnType<typeof vi.fn>;

function mountDialog(open: boolean): VueWrapper {
    mounted = mount(RecoveryCodesDialog, {
        attachTo: document.body,
        props: { open, codes: CODES },
    });

    return mounted;
}

function buttonWith(text: string): HTMLButtonElement | undefined {
    return [...document.querySelectorAll<HTMLButtonElement>('button')].find(
        (button) => button.textContent?.trim() === text,
    );
}

beforeEach(() => {
    writeText = vi.fn(() => Promise.resolve());
    Object.defineProperty(navigator, 'clipboard', {
        value: { writeText },
        configurable: true,
    });
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    vi.clearAllMocks();
    document.body.innerHTML = '';
});

describe('the recovery codes dialog', () => {
    it('shows every code the learner is about to lose', async () => {
        mountDialog(true);
        await flushPromises();

        expect(document.body.textContent).toContain('recovery codes');
        CODES.forEach((code) =>
            expect(document.body.textContent).toContain(code),
        );
    });

    it('keeps the codes off the page while it is closed', async () => {
        mountDialog(false);
        await flushPromises();

        CODES.forEach((code) =>
            expect(document.body.textContent).not.toContain(code),
        );
    });

    it('copies the whole set, one code per line', async () => {
        mountDialog(true);
        await flushPromises();

        buttonWith('Copy codes')?.click();
        await flushPromises();

        expect(writeText).toHaveBeenCalledWith(CODES.join('\n'));
        expect(toast.success).toHaveBeenCalledTimes(1);
        expect(document.body.textContent).toContain('Copied');
    });

    it('shows the codes in the order they were issued', async () => {
        mountDialog(true);
        await flushPromises();

        const shown = [
            ...document.querySelectorAll('[data-recovery-code]'),
        ].map((item) => item.textContent?.trim());

        expect(shown).toEqual(CODES);
    });

    it('explains how to copy by hand when the browser refuses', async () => {
        writeText.mockRejectedValueOnce(new Error('denied'));

        mountDialog(true);
        await flushPromises();

        buttonWith('Copy codes')?.click();
        await flushPromises();

        expect(toast.success).not.toHaveBeenCalled();
        expect(toast.error).toHaveBeenCalledWith(
            expect.stringContaining('copy them yourself'),
        );
        expect(document.body.textContent).not.toContain('Copied');
    });

    it('closes only when the learner says the codes are saved', async () => {
        const wrapper = mountDialog(true);
        await flushPromises();

        buttonWith('I’ve saved my codes')?.click();
        await flushPromises();

        expect(wrapper.emitted('update:open')).toEqual([[false]]);
    });

    it('offers no way out except saying the codes are saved', async () => {
        mountDialog(true);
        await flushPromises();

        const closers = [
            ...document.querySelectorAll('[data-slot="dialog-close"]'),
        ].map((button) => button.textContent?.trim());

        expect(closers).toEqual(['I’ve saved my codes']);
    });

    it('does not let the escape key hide the codes', async () => {
        const wrapper = mountDialog(true);
        await flushPromises();

        document.dispatchEvent(
            new KeyboardEvent('keydown', {
                key: 'Escape',
                bubbles: true,
                cancelable: true,
            }),
        );
        await flushPromises();

        expect(wrapper.emitted('update:open')).toBeUndefined();
        expect(document.body.textContent).toContain('ABCDE-FGHIJ');
    });
});
