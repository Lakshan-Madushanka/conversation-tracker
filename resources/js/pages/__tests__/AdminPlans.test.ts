import { flushPromises, mount } from '@vue/test-utils';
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
import { toast } from 'vue-sonner';
import Plans from '@/pages/admin/Plans.vue';
import type { AdminPlanRow, AdminPlansOverview } from '@/types';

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

function plan(overrides: Partial<AdminPlanRow> = {}): AdminPlanRow {
    return {
        id: 1,
        slug: 'starter',
        name: 'Starter',
        label: 'Getting started',
        price: '$5.00',
        price_cents: 500,
        credits: 500,
        credit_value: '0.01',
        description: null,
        configured: true,
        sync_state: 'synced',
        pending_price_moves: 0,
        is_active: true,
        subscribers: 0,
        editable: true,
        features: ['First feature', 'Second feature'],
        ...overrides,
    };
}

function overview(
    overrides: Partial<AdminPlansOverview> = {},
): AdminPlansOverview {
    return {
        plans: [plan()],
        commonFeatures: ['Shared benefit'],
        offered: true,
        ...overrides,
    };
}

function featureValues(): string[] {
    return [
        ...document.querySelectorAll<HTMLInputElement>(
            'input[aria-label="Feature text"]',
        ),
    ].map((input) => input.value);
}

function benefitValues(): string[] {
    return [
        ...document.querySelectorAll<HTMLInputElement>(
            'input[aria-label="Benefit text"]',
        ),
    ].map((input) => input.value);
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

function mountPage(props: AdminPlansOverview = overview()) {
    wrapper = mount(Plans, { props, attachTo: document.body });

    return wrapper;
}

function buttonWithText(text: string): HTMLButtonElement | undefined {
    return [...document.querySelectorAll<HTMLButtonElement>('button')].find(
        (button) => button.textContent?.trim() === text,
    );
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

describe('admin plan actions', () => {
    it('shows a success toast after toggling a plan on or off', async () => {
        const put = vi
            .spyOn(router, 'put')
            .mockImplementation((_url, _data, options) => {
                inertia.flash.success = 'Starter has been deactivated.';
                options?.onSuccess?.({
                    props: { flash: inertia.flash },
                } as never);
            });
        const success = vi.spyOn(toast, 'success');
        const page = mountPage();

        await page.find('[role="switch"]').trigger('click');

        expect(put).toHaveBeenCalled();
        expect(success).toHaveBeenCalledWith('Starter has been deactivated.');
    });

    it('adds a shared benefit from the Add button', async () => {
        const page = mountPage();

        const benefitInput = page.find('#new-benefit');
        await benefitInput.setValue('Extra benefit');
        expect((page.vm as unknown as { newBenefit: string }).newBenefit).toBe(
            'Extra benefit',
        );
        const addButton = buttonWithText('Add');
        expect(addButton).not.toBeUndefined();
        addButton!.click();
        await nextTick();
        await flushPromises();

        expect(benefitValues()).toContain('Extra benefit');
        expect(
            (page.find('#new-benefit').element as HTMLInputElement).value,
        ).toBe('');
    });

    it('adds a shared benefit when Enter is pressed', async () => {
        const page = mountPage();

        await page.find('#new-benefit').setValue('Entered benefit');
        await page.find('#new-benefit').trigger('keydown.enter');
        await nextTick();
        await flushPromises();

        expect(benefitValues()).toContain('Entered benefit');
        expect(
            (page.find('#new-benefit').element as HTMLInputElement).value,
        ).toBe('');
    });

    it('updates a row as its text is edited', async () => {
        const page = mountPage();

        await page
            .find('input[aria-label="Benefit text"]')
            .setValue('Updated benefit');

        expect(benefitValues()).toEqual(['Updated benefit']);
        expect(
            (page.vm as unknown as { benefitRows: { body: string }[] })
                .benefitRows[0].body,
        ).toBe('Updated benefit');
    });

    it('adds a plan feature from the Add button', async () => {
        const page = mountPage();

        await page
            .findAll('button')
            .find((button) => button.text().trim() === 'Edit')
            ?.trigger('click');
        await flushPromises();
        await nextTick();

        const featureInput =
            document.querySelector<HTMLInputElement>('#new-plan-feature');
        expect(featureInput).not.toBeNull();

        (featureInput as HTMLInputElement).value = 'Extra feature';
        (featureInput as HTMLInputElement).dispatchEvent(
            new Event('input', { bubbles: true }),
        );
        await nextTick();
        expect(
            (page.vm as unknown as { newPlanFeature: string }).newPlanFeature,
        ).toBe('Extra feature');
        const addButton = [
            ...document.querySelectorAll<HTMLButtonElement>('button'),
        ].find(
            (button) =>
                button.textContent?.trim() === 'Add' &&
                button.closest('div')?.querySelector('#new-plan-feature') !==
                    null,
        );
        expect(addButton).toBeDefined();
        addButton!.click();
        await nextTick();
        await flushPromises();

        expect(featureValues()).toContain('Extra feature');
        expect((featureInput as HTMLInputElement).value).toBe('');
    });

    it('adds a plan feature when Enter is pressed', async () => {
        const page = mountPage();

        await page
            .findAll('button')
            .find((button) => button.text().trim() === 'Edit')
            ?.trigger('click');
        await flushPromises();
        await nextTick();

        const input =
            document.querySelector<HTMLInputElement>('#new-plan-feature');
        expect(input).not.toBeNull();

        input!.value = 'Entered feature';
        input!.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();
        input!.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }),
        );
        await nextTick();
        await flushPromises();

        expect(featureValues()).toContain('Entered feature');
        expect(input!.value).toBe('');
    });

    it('asks before removing a plan feature and only removes it on confirm', async () => {
        const page = mountPage();

        await page
            .findAll('button')
            .find((button) => button.text().trim() === 'Edit')
            ?.trigger('click');
        await flushPromises();
        await nextTick();

        const removeButton = document.querySelector<HTMLButtonElement>(
            'button[aria-label="Remove feature"]',
        );

        expect(removeButton).not.toBeNull();

        removeButton?.click();
        await nextTick();

        expect(document.body.textContent).toContain(
            'Remove this plan feature?',
        );
        expect(document.body.textContent).toContain(
            '“First feature” will be removed when you save the plan.',
        );
        expect(
            document.querySelector('[data-slot="alert-dialog-media"]')
                ?.className,
        ).toContain('bg-warning-muted');

        buttonWithText('Keep feature')?.click();
        await nextTick();
        await flushPromises();

        expect(featureValues()).toEqual(['First feature', 'Second feature']);

        document
            .querySelector<HTMLButtonElement>(
                'button[aria-label="Remove feature"]',
            )
            ?.click();
        await nextTick();
        await flushPromises();

        buttonWithText('Remove feature')?.click();
        await nextTick();
        await flushPromises();

        expect(featureValues()).toEqual(['Second feature']);
    });

    it('warns and cancels navigation away from unsaved edits', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
        const page = mountPage();

        await page.find('#new-benefit').setValue('Unsaved benefit');

        expect(beforeHandler).toBeDefined();
        expect(beforeHandler!(beforeEvent())).toBe(false);
        expect(confirmSpy).toHaveBeenCalledWith(
            'You have unsaved changes. Leave this page?',
        );
    });

    it('lets navigation continue when there are no unsaved edits', () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(true);
        mountPage();

        expect(beforeHandler!(beforeEvent())).toBeUndefined();
        expect(confirmSpy).not.toHaveBeenCalled();
    });

    it('does not warn for the page own save requests', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(true);
        const page = mountPage();

        await page.find('#new-benefit').setValue('Unsaved benefit');

        expect(beforeHandler!(beforeEvent({ method: 'post' }))).toBeUndefined();
        expect(beforeHandler!(beforeEvent({ prefetch: true }))).toBeUndefined();
        expect(confirmSpy).not.toHaveBeenCalled();
    });

    it('asks before closing the plan dialog only when it has unsaved edits', async () => {
        const page = mountPage();
        const confirmSpy = vi.spyOn(window, 'confirm');
        const openEdit = async () => {
            await page
                .findAll('button')
                .find((button) => button.text().trim() === 'Edit')
                ?.trigger('click');
            await flushPromises();
            await nextTick();
        };

        await openEdit();
        buttonWithText('Cancel')?.click();
        await nextTick();
        await flushPromises();

        expect(document.body.textContent).not.toContain(
            'Discard unsaved changes?',
        );
        expect(document.querySelector('#new-plan-feature')).toBeNull();

        await openEdit();
        const featureInput =
            document.querySelector<HTMLInputElement>('#new-plan-feature');
        featureInput!.value = 'Unsaved feature';
        featureInput!.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();

        buttonWithText('Cancel')?.click();
        await nextTick();
        await flushPromises();

        expect(document.body.textContent).toContain('Discard unsaved changes?');
        expect(confirmSpy).not.toHaveBeenCalled();
        expect(document.querySelector('#new-plan-feature')).not.toBeNull();

        buttonWithText('Keep editing')?.click();
        await nextTick();
        await flushPromises();

        expect(document.body.textContent).not.toContain(
            'Discard unsaved changes?',
        );
        expect(document.querySelector('#new-plan-feature')).not.toBeNull();

        buttonWithText('Cancel')?.click();
        await nextTick();
        await flushPromises();
        buttonWithText('Discard changes')?.click();
        await nextTick();
        await flushPromises();

        expect(document.querySelector('#new-plan-feature')).toBeNull();
    });

    it('warns on browser back with unsaved edits and stays on the page', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);
        const pushStateSpy = vi.spyOn(window.history, 'pushState');
        const page = mountPage();

        await page.find('#new-benefit').setValue('Unsaved benefit');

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

        await page.find('#new-benefit').setValue('Unsaved benefit');

        const event = new Event('beforeunload', { cancelable: true });
        window.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
    });
});
