import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    AiModeError,
    autofillQuestionFeedback,
    lockQuestion,
    nextRolePlayQuestion,
    suggestTopics,
    unlockQuestion,
} from '@/lib/ai-mode';

function jsonResponse(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

function stubFetch(response: Response) {
    const mock = vi.fn(
        async (_url: string, _init?: RequestInit): Promise<Response> => response,
    );
    vi.stubGlobal('fetch', mock);

    return mock;
}

afterEach(() => {
    vi.unstubAllGlobals();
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
        expect(JSON.parse(String(mock.mock.calls[0][1]?.body))).toEqual({
            description: 'travel words',
        });
    });

    it('sends no description when the learner left the box empty', async () => {
        const mock = stubFetch(
            jsonResponse({ topics: ['X'], credits_used: '4', balance: '1' }),
        );

        await suggestTopics('   ');

        expect(JSON.parse(String(mock.mock.calls[0][1]?.body))).toEqual({});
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
        expect(JSON.parse(String(mock.mock.calls[0][1]?.body))).toEqual({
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
        expect(JSON.parse(String(mock.mock.calls[0][1]?.body))).toMatchObject({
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
        expect(JSON.parse(String(mock.mock.calls[0][1]?.body))).toEqual({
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
