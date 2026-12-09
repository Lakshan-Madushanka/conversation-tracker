import { nextTick } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import TwoFactorChallenge from '@/pages/auth/TwoFactorChallenge.vue';
import { cancel, store } from '@/routes/two-factor/challenge';

type ChallengeForm = {
    code: string;
    recovery_code: string;
    processing: boolean;
    errors: Record<string, string>;
    post: (
        url: string,
        options: Record<string, (value?: unknown) => void>,
    ) => void;
    clearErrors: () => void;
    reset: (field: string) => void;
};

const inertia = vi.hoisted(() => ({
    posts: [] as Array<{
        url: string;
        data: { code: string; recovery_code: string };
        options: Record<string, (value?: unknown) => void>;
    }>,
    cancelPosts: [] as string[],
    form: null as ChallengeForm | null,
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const { reactive } = await import('vue');

    const form = reactive<ChallengeForm>({
        code: '',
        recovery_code: '',
        processing: false,
        errors: {},
        post(url, options) {
            inertia.posts.push({
                url,
                data: { code: form.code, recovery_code: form.recovery_code },
                options,
            });
        },
        clearErrors() {
            form.errors = {};
        },
        reset(field) {
            if (field === 'code') {
                form.code = '';
            } else {
                form.recovery_code = '';
            }
        },
    });

    inertia.form = form;

    return {
        ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
        Head: { name: 'Head', render: () => null },
        useForm: () => form,
        usePage: () => ({
            props: {
                throttle: null,
                errors: {},
            },
        }),
        router: {
            post: (url: string): void => {
                inertia.cancelPosts.push(url);
            },
        },
    };
});

let mounted: ReturnType<typeof mount> | undefined;

function mountChallenge(
    props: { status?: string | null } = {},
): ReturnType<typeof mount> {
    mounted = mount(TwoFactorChallenge, { props });

    return mounted;
}

function challengeForm(): ChallengeForm {
    if (inertia.form === null) {
        throw new Error('The challenge form was not created.');
    }

    return inertia.form;
}

function buttonWith(
    wrapper: ReturnType<typeof mount>,
    text: string,
): ReturnType<ReturnType<typeof mount>['findAll']>[number] | undefined {
    return wrapper
        .findAll('button')
        .find((button) => button.text().trim() === text);
}

beforeEach(() => {
    inertia.posts.length = 0;
    inertia.cancelPosts.length = 0;

    const form = challengeForm();
    form.code = '';
    form.recovery_code = '';
    form.processing = false;
    form.errors = {};
});

afterEach(() => {
    mounted?.unmount();
    mounted = undefined;
    document.body.innerHTML = '';
});

describe('the two-factor challenge page', () => {
    it('asks for an authenticator code first', () => {
        const wrapper = mountChallenge();

        expect(wrapper.text()).toContain('Six-digit code');
        expect(wrapper.get('[role="group"]').attributes('aria-label')).toBe(
            'Choose how to confirm',
        );

        const input = wrapper.get('#code');

        expect(input.attributes('inputmode')).toBe('numeric');
        expect(input.attributes('autocomplete')).toBe('one-time-code');
        expect(input.attributes('maxlength')).toBe('6');
        expect(wrapper.find('#recovery-code').exists()).toBe(false);
    });

    it('switches to a recovery code and posts only the active field', async () => {
        const wrapper = mountChallenge();

        await wrapper.get('#code').setValue('123456');
        await buttonWith(wrapper, 'Recovery code')?.trigger('click');

        expect(challengeForm().code).toBe('');
        expect(wrapper.find('#code').exists()).toBe(false);

        await wrapper.get('#recovery-code').setValue('abcde-fghij');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(inertia.posts).toHaveLength(1);
        expect(inertia.posts[0].url).toBe(store.url());
        expect(inertia.posts[0].data).toEqual({
            code: '',
            recovery_code: 'abcde-fghij',
        });
    });

    it('announces a wrong code, clears the field for a retry', async () => {
        const wrapper = mountChallenge();

        await wrapper.get('#code').setValue('000000');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        inertia.posts[0].options.onError?.();
        await nextTick();

        expect(challengeForm().code).toBe('');

        challengeForm().errors = {
            code: 'That code did not match. Try again or use a recovery code.',
        };
        await nextTick();

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'That code did not match.',
        );
        expect(wrapper.get('#code').attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('#code').attributes('aria-describedby')).toBe(
            'code-error',
        );
        expect(wrapper.get('#code-error').text()).toContain(
            'That code did not match.',
        );
    });

    it('shows the same kind of error for a wrong recovery code', async () => {
        const wrapper = mountChallenge();

        await buttonWith(wrapper, 'Recovery code')?.trigger('click');
        challengeForm().errors = {
            recovery_code:
                'That code did not match. Try again or use a recovery code.',
        };
        await nextTick();

        expect(wrapper.get('[role="alert"]').text()).toContain(
            'That code did not match.',
        );
        expect(
            wrapper.get('#recovery-code').attributes('aria-describedby'),
        ).toBe('recovery-code-error');
    });

    it('shows a calm status when the attempt expired', () => {
        const wrapper = mountChallenge({
            status: 'Your sign-in attempt expired. Please sign in again.',
        });

        expect(wrapper.get('[role="status"]').text()).toContain(
            'Your sign-in attempt expired.',
        );
    });

    it('cancels the pending challenge and returns to sign-in', async () => {
        const wrapper = mountChallenge();

        await buttonWith(wrapper, 'Cancel and sign in again')?.trigger('click');

        expect(inertia.cancelPosts).toEqual([cancel.url()]);
    });
});
