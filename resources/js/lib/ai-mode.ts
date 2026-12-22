/**
 * The AI Mode calls the editor makes.
 *
 * Every one of them is paid, so every one of them can be refused. A refusal comes
 * back as a small JSON contract — a reason the screen can branch on, a sentence to
 * show, and the plans address when the reason is money or access — and this file is
 * the only place that reads it. Nothing here decides whether a learner may spend
 * credits: the server refuses and this side repeats what it said.
 *
 * A call that never reached the app, or whose answer was not the JSON promised, is
 * `unavailable` too. The learner is told the same calm thing either way, and a
 * failure is never presented as an empty answer.
 */

import { jsonRequest } from '@/lib/http';
import {
    autofill as autofillRoute,
    lock as lockRoute,
    rolePlay,
    topics as topicsRoute,
    unlock as unlockRoute,
} from '@/routes/ai';
import type {
    AiFeedbackResult,
    AiLockResult,
    AiModeConfig,
    AiQuestionResult,
    AiRefusalReason,
    AiFeatureKey,
    AiTopicsResult,
    AiTurnContext,
} from '@/types';

/** A refusal the server sent, in the form the editor explains. */
export class AiModeError extends Error {
    public constructor(
        readonly reason: AiRefusalReason,
        message: string,
        readonly plansUrl: string | null = null,
    ) {
        super(message);
        this.name = 'AiModeError';
    }
}

/** The sentence shown when a call fails before any reason arrives. */
const UNAVAILABLE_MESSAGE =
    'AI Mode is not answering right now. Please try again in a moment.';

/** How the editor presents one AI feature, from the readiness the page was given. */
export type AiOffer =
    /** Offer it: the feature is configured and the learner can pay for it. */
    | 'available'
    /** Show the option disabled until an admin configures a priced model. */
    | 'unavailable'
    /** Show it disabled with the plans address: the credits, not the feature, ran out. */
    | 'out_of_credits'
    /** Offer nothing at all. */
    | 'hidden';

/**
 * Whether a learner is offered one AI feature.
 *
 * The server already decided this; the page is only repeating it so no screen
 * offers a button the gateway would refuse. A learner without Premium is offered
 * nothing at all, which is also what keeps the avatar and speech models from being
 * downloaded. A Premium learner sees a disabled option when its feature is not
 * configured, so its availability is clear without offering a call the gateway
 * would refuse. Out of credits is shown as a plans link instead.
 */
export function aiOffer(
    config: AiModeConfig | undefined,
    feature: AiFeatureKey,
): AiOffer {
    if (config === undefined || config.blocker === 'premium_required') {
        return 'hidden';
    }

    const readiness = config.features[feature];

    if (readiness?.ready === true) {
        return 'available';
    }

    if (config.blocker === 'credits_exhausted') {
        return 'out_of_credits';
    }

    return 'unavailable';
}

/**
 * Whether this learner is in AI Mode at all.
 *
 * The on-device speech model costs no credits, so it follows access rather than
 * balance: a Premium learner who has run out of credits still speaks their answer.
 * This is also the gate that keeps the Whisper bundle away from a learner outside
 * AI Mode, since nothing behind it is loaded for them.
 */
export function inAiMode(config: AiModeConfig | undefined): boolean {
    return config !== undefined && config.blocker !== 'premium_required';
}

/**
 * The body of a refusal, or null when the answer was not the JSON promised — a
 * session that expired mid-edit, for instance, which answers with a page.
 */
function refusalOf(payload: unknown): {
    reason: AiRefusalReason;
    message: string;
    plans_url?: string;
} | null {
    if (typeof payload !== 'object' || payload === null) {
        return null;
    }

    const body = payload as Record<string, unknown>;

    if (typeof body.reason !== 'string') {
        return null;
    }

    return {
        reason: body.reason as AiRefusalReason,
        message:
            typeof body.message === 'string'
                ? body.message
                : UNAVAILABLE_MESSAGE,
        ...(typeof body.plans_url === 'string'
            ? { plans_url: body.plans_url }
            : {}),
    };
}

/** Ask for JSON, and turn anything other than a successful answer into a refusal. */
async function call<T>(url: string, body?: unknown): Promise<T> {
    let response: Response;

    try {
        response = await jsonRequest(url, {
            method: 'POST',
            ...(body === undefined ? {} : { body: JSON.stringify(body) }),
        });
    } catch {
        throw new AiModeError('unavailable', UNAVAILABLE_MESSAGE);
    }

    let payload: unknown = null;

    try {
        payload = await response.json();
    } catch {
        payload = null;
    }

    if (!response.ok) {
        const refusal = refusalOf(payload);

        throw new AiModeError(
            refusal?.reason ??
                (response.status === 404 ? 'not_found' : 'unavailable'),
            refusal?.message ?? UNAVAILABLE_MESSAGE,
            refusal?.plans_url ?? null,
        );
    }

    if (
        typeof window !== 'undefined' &&
        typeof payload === 'object' &&
        payload !== null &&
        'credits_used' in payload &&
        'balance' in payload &&
        typeof payload.balance === 'string'
    ) {
        window.dispatchEvent(
            new CustomEvent('credit-balance-updated', {
                detail: payload.balance,
            }),
        );
    }

    return payload as T;
}

/** Topics for the popup, from an optional description of what to practise. */
export function suggestTopics(
    description: string | null,
): Promise<AiTopicsResult> {
    return call<AiTopicsResult>(
        topicsRoute.url(),
        description === null || description.trim() === ''
            ? {}
            : { description },
    );
}

/**
 * The next role-play question for a topic, given the ones already asked so the
 * scene moves along instead of repeating an opener.
 */
export function nextRolePlayQuestion(
    topic: string,
    asked: string[],
): Promise<AiQuestionResult> {
    return call<AiQuestionResult>(rolePlay.url(), { topic, asked });
}

/** Mark one answered question and return what its remark and boxes should hold. */
export function autofillQuestionFeedback(request: {
    topic: string;
    question: string;
    answer: string;
    turns: AiTurnContext[];
}): Promise<AiFeedbackResult> {
    return call<AiFeedbackResult>(autofillRoute.url(), request);
}

/**
 * Records that the AI wrote a question's fields. Locking costs nothing, so a
 * refusal here is about the question or the learner's access, not about credits.
 */
export function lockQuestion(
    sessionId: number,
    questionId: number,
): Promise<AiLockResult> {
    return call<AiLockResult>(lockRoute.url(sessionId), {
        question_id: questionId,
    });
}

/** Release a lock the learner was warned about before asking for. */
export function unlockQuestion(
    sessionId: number,
    questionId: number,
): Promise<AiLockResult> {
    return call<AiLockResult>(unlockRoute.url(sessionId), {
        question_id: questionId,
    });
}
