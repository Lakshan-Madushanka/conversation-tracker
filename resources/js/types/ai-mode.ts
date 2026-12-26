/**
 * What AI Mode sends and receives.
 *
 * The names here follow the server's own: `app/Http/Controllers/AiModeController`
 * answers with these keys, and `app/Queries/AiModeAccess` decides which features
 * the editor is allowed to offer. A row of feedback keeps the fields the model was
 * asked for (`original`, `correction`, `word`, `phrase`), not the editor's column
 * names — the editor maps them through its own row builder so formatted columns
 * are escaped there.
 *
 * No type here carries audio. A spoken answer is transcribed in the browser and
 * only its words are sent.
 */

/** The paid AI features an admin can price and switch on. */
export type AiFeatureKey =
    | 'topic_suggestion'
    | 'role_play_question'
    | 'feedback_autofill';

/** Why a feature cannot answer, in the words the server refuses with. */
export type AiBlocker = 'premium_required' | 'credits_exhausted';

/** Why a request was refused, including the reasons only a call can return. */
export type AiRefusalReason =
    | AiBlocker
    /** The model answered with nothing usable; no credits were spent. */
    | 'unusable_answer'
    /** A provider failure, or a model the admin has not priced. */
    | 'unavailable'
    /** The named question is not part of this learner's session. */
    | 'not_found'
    /** Validation refused the payload before any call was made. */
    | 'validation';

/** One feature's readiness, as `AiModeAccess` reports it with the page. */
export interface AiFeatureReadiness {
    ready: boolean;
    reason: 'not_configured' | 'not_priced' | AiBlocker | null;
}

/** The `ai` prop every editor screen is rendered with. */
export interface AiModeConfig {
    /** What stops every AI call right now, or null when nothing does. */
    blocker: AiBlocker | null;
    features: Partial<Record<AiFeatureKey, AiFeatureReadiness>>;
    plans_url: string;
}

/** What a paid answer cost and what is left, on every successful call. */
export interface AiCallCost {
    credits_used: string;
    balance: string;
}

/** The topic popup's answer. */
export interface AiTopicsResult extends AiCallCost {
    topics: string[];
}

/** One role-play turn: the part the AI plays, and the question it asks. */
export interface AiQuestionResult extends AiCallCost {
    role: string;
    question: string;
}

export interface AiMistakeRow {
    original: string;
    correction: string;
    reason: string;
}

export interface AiWordRow {
    word: string;
    meaning: string;
    example: string;
}

export interface AiPhraseRow {
    phrase: string;
    meaning: string;
    example: string;
}

/** One grammar note the AI wrote, already safe HTML for the editor. */
export interface AiGrammarNoteResult {
    html: string;
    /** True when the key part could not be bolded, so Review cannot use it yet. */
    needs_bold: boolean;
}

/** The five boxes and the overall remark for one answered question. */
export interface AiFeedbackResult extends AiCallCost {
    overall_feedback?: string;
    mistakes: AiMistakeRow[];
    vocabulary: AiWordRow[];
    phrases: AiPhraseRow[];
    grammar_notes: AiGrammarNoteResult[];
    natural_version: string;
}

/** A turn the learner already worked through, sent as marking context. */
export interface AiTurnContext {
    question: string;
    answer: string;
}

/** The lock state the editor keeps for a question the AI filled. */
export interface AiLockResult {
    locked: boolean;
    ai_filled_at: string | null;
}

/** Where a card sits on the server, once its session and row have saved. */
export interface AiLockTarget {
    sessionId: number | null;
    questionId: number | undefined;
}
