import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    AiModeError,
    aiOffer,
    autofillQuestionFeedback,
    inAiMode,
    lockQuestion,
    nextRolePlayQuestion,
    suggestTopics,
    unlockQuestion,
} from '@/lib/ai-mode';
import type { AiModeConfig } from '@/types';

function jsonResponse(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

function stubFetch(response: Response) {
    const mock = vi.fn(
        async (_url: string, _init?: RequestInit): Promise<Response> =>
            response,
    );
    vi.stubGlobal('fetch', mock);

    return mock;
}

/** What the first call sent, read back as the JSON the client wrote. */
function sentBody(mock: ReturnType<typeof stubFetch>): Record<string, unknown> {
    return JSON.parse((mock.mock.calls[0]?.[1]?.body ?? '{}') as string);
}

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('what the editor is allowed to offer', () => {
    function config(overrides: Partial<AiModeConfig> = {}): AiModeConfig {
        return {
            blocker: null,
            features: {
                topic_suggestion: { ready: true, reason: null },
                role_play_question: { ready: true, reason: null },
                feedback_autofill: { ready: true, reason: null },
            },
            plans_url: 'http://localhost/plans',
            ...overrides,
        };
    }

    it('offers a feature the page says can answer', () => {
        expect(aiOffer(config(), 'topic_suggestion')).toBe('available');
    });

    it('offers nothing when the page carries no readiness at all', () => {
        expect(aiOffer(undefined, 'topic_suggestion')).toBe('hidden');
    });

    it('offers nothing to a learner without Premium, whoever the feature is for', () => {
        const lapsed = config({
            blocker: 'premium_required',
            features: {},
        });

        expect(aiOffer(lapsed, 'topic_suggestion')).toBe('hidden');
        expect(aiOffer(lapsed, 'role_play_question')).toBe('hidden');
    });

    it('marks a feature the admin has not configured or priced unavailable', () => {
        const notReady = config({
            features: {
                topic_suggestion: { ready: false, reason: 'not_configured' },
                feedback_autofill: { ready: false, reason: 'not_priced' },
            },
        });

        expect(aiOffer(notReady, 'topic_suggestion')).toBe('unavailable');
        expect(aiOffer(notReady, 'feedback_autofill')).toBe('unavailable');
    });

    it('shows an exhausted balance as its own answer, not as a missing feature', () => {
        const broke = config({
            blocker: 'credits_exhausted',
            features: {
                feedback_autofill: {
                    ready: false,
                    reason: 'credits_exhausted',
                },
            },
        });

        expect(aiOffer(broke, 'feedback_autofill')).toBe('out_of_credits');
    });

    /**
     * The on-device model is free to run, so it follows access. This is also what
     * keeps the Whisper bundle off a learner who is not in AI Mode.
     */
    it('keeps the device-side speech with the learner, not with the balance', () => {
        expect(inAiMode(undefined)).toBe(false);
        expect(inAiMode(config({ blocker: 'premium_required' }))).toBe(false);
        expect(inAiMode(config({ blocker: 'credits_exhausted' }))).toBe(true);
        expect(inAiMode(config())).toBe(true);
    });
});

describe('what a paid answer comes back as', () => {
    it('asks for topics and keeps the cost the server reported', async () => {
        const answer = {
            topics: ['Ordering coffee', 'A delayed train'],
            credits_used: '4',
            balance: '246.00000000',
        };
        const mock = stubFetch(jsonResponse(answer));

        await expect(suggestTopics('travel words')).resolves.toEqual(answer);

        expect(mock.mock.calls[0][0]).toContain('/ai/topics');
        expect(sentBody(mock)).toEqual({
            description: 'travel words',
        });
    });

    it('sends no description when the learner left the box empty', async () => {
        const mock = stubFetch(
            jsonResponse({ topics: ['X'], credits_used: '4', balance: '1' }),
        );

        await suggestTopics('   ');

        expect(sentBody(mock)).toEqual({});
    });

    it('carries the questions already asked so the next one differs', async () => {
        const mock = stubFetch(
            jsonResponse({
                role: 'a barista',
                question: 'What would you like?',
                credits_used: '6',
                balance: '240.00000000',
            }),
        );

        await nextRolePlayQuestion('cafés', ['What is your name?']);

        expect(mock.mock.calls[0][0]).toContain('/ai/role-play');
        expect(sentBody(mock)).toEqual({
            topic: 'cafés',
            asked: ['What is your name?'],
        });
    });

    it('marks an answered turn with the context before it', async () => {
        const mock = stubFetch(
            jsonResponse({
                mistakes: [],
                vocabulary: [],
                phrases: [],
                grammar_notes: [],
                natural_version: 'I would like a flat white.',
                credits_used: '9',
                balance: '231.00000000',
            }),
        );

        await autofillQuestionFeedback({
            topic: 'cafés',
            question: 'What would you like?',
            answer: 'I want a coffee.',
            turns: [{ question: 'Welcome in.', answer: 'Thank you.' }],
        });

        expect(mock.mock.calls[0][0]).toContain('/ai/autofill');
        expect(sentBody(mock)).toMatchObject({
            question: 'What would you like?',
            answer: 'I want a coffee.',
            turns: [{ question: 'Welcome in.', answer: 'Thank you.' }],
        });
    });
});

describe('a lock that costs nothing', () => {
    it('names the question to the session it belongs to', async () => {
        const mock = stubFetch(
            jsonResponse({
                locked: true,
                ai_filled_at: '2026-12-15T10:00:00+00:00',
            }),
        );

        await expect(lockQuestion(7, 41)).resolves.toEqual({
            locked: true,
            ai_filled_at: '2026-12-15T10:00:00+00:00',
        });

        expect(mock.mock.calls[0][0]).toContain('/sessions/7/ai/lock');
        expect(sentBody(mock)).toEqual({
            question_id: 41,
        });
    });

    it('releases the same way', async () => {
        const mock = stubFetch(
            jsonResponse({ locked: false, ai_filled_at: null }),
        );

        await expect(unlockQuestion(7, 41)).resolves.toEqual({
            locked: false,
            ai_filled_at: null,
        });

        expect(mock.mock.calls[0][0]).toContain('/sessions/7/ai/unlock');
    });
});

describe('a refusal the screen can explain', () => {
    it('keeps the reason and the plans address for an exhausted balance', async () => {
        stubFetch(
            jsonResponse(
                {
                    reason: 'credits_exhausted',
                    message: 'You are out of AI credits.',
                    plans_url: 'http://localhost/plans',
                },
                402,
            ),
        );

        const error = await suggestTopics(null).catch(
            (caught: unknown) => caught,
        );

        expect(error).toBeInstanceOf(AiModeError);
        expect(error).toMatchObject({
            reason: 'credits_exhausted',
            message: 'You are out of AI credits.',
            plansUrl: 'http://localhost/plans',
        });
    });

    it('reads a lapsed subscription as its own reason', async () => {
        stubFetch(
            jsonResponse(
                { reason: 'premium_required', message: 'Premium has ended.' },
                403,
            ),
        );

        const error = await nextRolePlayQuestion('cafés', []).catch(
            (caught: unknown) => caught,
        );

        expect(error).toBeInstanceOf(AiModeError);
        expect(error).toMatchObject({
            reason: 'premium_required',
            plansUrl: null,
        });
    });

    it('treats a question that is not in this session as missing', async () => {
        stubFetch(
            jsonResponse(
                {
                    reason: 'not_found',
                    message: 'That question is not part of this session.',
                },
                404,
            ),
        );

        const error = await lockQuestion(7, 99).catch(
            (caught: unknown) => caught,
        );

        expect(error).toBeInstanceOf(AiModeError);
        expect(error).toMatchObject({
            reason: 'not_found',
            message: 'That question is not part of this session.',
        });
    });

    it('never repeats a provider’s own words back to the learner', async () => {
        stubFetch(jsonResponse('<html>Too many requests</html>', 503));

        const error = await suggestTopics(null).catch(
            (caught: unknown) => caught,
        );

        expect(error).toBeInstanceOf(AiModeError);
        expect(error).toMatchObject({
            reason: 'unavailable',
            message:
                'AI Mode is not answering right now. Please try again in a moment.',
        });
    });

    it('says the same thing when the request never reached the app', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => {
                throw new TypeError('offline');
            }),
        );

        const error = await suggestTopics(null).catch(
            (caught: unknown) => caught,
        );

        expect(error).toBeInstanceOf(AiModeError);
        expect(error).toMatchObject({ reason: 'unavailable' });
    });
});
