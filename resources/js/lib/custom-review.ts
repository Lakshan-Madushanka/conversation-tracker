/**
 * The custom reviews the learner is building, as every page shares them.
 *
 * A review is a saved record from the first item onward, so the only state a
 * page needs is which review its items are marked against — the one being
 * built, or none when several are. That is read from the server with the page
 * and kept here, so a list, an open panel and a session's reading page all
 * say the same thing.
 *
 * Every add carries the whole set the learner chose, never a toggle, so a
 * double press, a retry or a second tab cannot add the same item twice.
 *
 * Where an add goes, and whether it deserves a warning first, is decided by
 * the server. This file only asks the two questions the server sends back —
 * which review, and whether that many items is what they meant — and never
 * decides either of them itself. A refusal is the server's statement, shown
 * as it came and never argued with.
 */

import { ref } from 'vue';
import type {
    AutoSaveFunction,
    AutoSaveMarker,
    AutoSaveOutcome,
} from '@/composables/useAutoSave';
import { jsonRequest } from '@/lib/http';
import {
    clear as reviewClear,
    kinds as reviewKinds,
    show as reviewShow,
    status as reviewStatus,
    update as reviewUpdate,
} from '@/routes/customReviews';
import {
    index as attemptIndex,
    store as attemptStore,
} from '@/routes/customReviews/attempts';
import {
    destroy as reviewItemsDestroy,
    store as reviewItemsStore,
} from '@/routes/customReviews/items';
import type {
    AddReviewAnswer,
    AddReviewOutcome,
    CustomReviewAttemptPageData,
    CustomReviewCardData,
    CustomReviewKind,
    CustomReviewPracticeData,
    CustomReviewStatusValue,
    CustomReviewSummary,
    RemoveReviewResult,
} from '@/types';

/**
 * The size a review is warned about going past. Mirrors
 * `App\Support\CustomReviewRules::RECOMMENDED_ITEMS`; the server decides in
 * the end, so this only names the number the wording is written around.
 */
export const RECOMMENDED_ITEMS = 20;

/** The review a page marks its items against, or none to agree on. */
export const reviewTarget = ref<CustomReviewSummary | null>(null);

/** Which question is on screen: the picker, the warning, or neither. */
export const asking = ref<'review' | 'size' | ''>('');

/** The reviews the picker offers, most recently created first. */
export const reviewChoices = ref<CustomReviewSummary[]>([]);

/** The size the warning names. */
export const resultingCount = ref(0);

/**
 * The refusal the server last sent, in its own words, or nothing. A refusal
 * asks no question: it stands until the next add replaces it.
 */
export const refusalMessage = ref('');

/**
 * An add waiting on an answer. The whole request is kept, because either
 * answer is the same request with one thing settled: the review chosen, or
 * the size accepted.
 */
type Waiting = {
    kind: CustomReviewKind;
    identities: string[];
    reviewId: number | null;
    settle: ((outcome: AddReviewOutcome) => void) | null;
};

/**
 * The add the question on screen belongs to. Only one question can be open,
 * so an add started while another still waits takes it over — the earlier add
 * has written nothing, and is treated as one the learner turned down.
 */
let waiting: Waiting | null = null;

/** Takes what the server sent with the page, so the lists start in step. */
export function hydrateReviewTarget(
    target: CustomReviewSummary | null | undefined,
): void {
    reviewTarget.value = target ?? null;
}

/**
 * The address of a review's own page. `from` is where the learner came from,
 * so the review's Back button returns them there.
 */
export function reviewPageUrl(reviewId: number, from?: string): string {
    return reviewShow.url(reviewId, {
        query: from === undefined || from === '' ? undefined : { from },
    });
}

/**
 * Where the learner is standing, for the trip back from a review's page. Only
 * the path and its query travel; the server ignores anything that is not a
 * page of this app.
 */
export function currentReviewReturn(): string {
    if (typeof window === 'undefined') {
        return '/collections';
    }

    return `${window.location.pathname}${window.location.search}`;
}

/** A review item's accessible name for the controls that act on it. */
export function reviewItemName(kind: CustomReviewKind, title: string): string {
    const fallback: Record<CustomReviewKind, string> = {
        vocabulary: 'word',
        phrase: 'phrase',
        grammar_note: 'grammar note',
        mistake: 'mistake',
        question: 'question',
    };

    return title.trim() === '' ? fallback[kind] : title;
}

/** The count in words: "1 item", "5 items". */
export function reviewItemCountLabel(count: number): string {
    return `${count} ${count === 1 ? 'item' : 'items'}`;
}

/** The warning's line, naming the size the review would reach. */
export function reviewSizeMessage(count: number): string {
    return `This review will hold ${count} items. Long reviews take a while to practise.`;
}

/**
 * Whether a review holding this many items carries the size tag. The server
 * asks the same question in `CustomReviewRules::isTooMany`, so the number and
 * the boundary are the same on both sides.
 */
export function reviewIsTooMany(count: number): boolean {
    return count > RECOMMENDED_ITEMS;
}

/** The size tag's words, written the way the server writes them. */
export function reviewTooManyLabel(count: number): string {
    return `Too Many Items · ${reviewItemCountLabel(count)}`;
}

/** Every kind a review can hold, in the order its page groups them. */
export const ALL_CUSTOM_REVIEW_KINDS: CustomReviewKind[] = [
    'vocabulary',
    'phrase',
    'grammar_note',
    'mistake',
    'question',
];

/** The collections' own words for each kind, as the backend names them. */
const KIND_WORDS: Record<CustomReviewKind, string> = {
    vocabulary: 'Words',
    phrase: 'Phrases',
    grammar_note: 'Grammar notes',
    mistake: 'Mistakes',
    question: 'Questions',
};

/**
 * The allowed-kinds label, written the way `App\Support\CustomReviewKinds`
 * writes it. Used while the page takes the learner's choice optimistically, so
 * the badge and the control move together before the server answers; every
 * other place reads the server's own label.
 */
export function reviewKindsLabel(
    allowedKinds: CustomReviewKind[] | null,
): string {
    const chosen =
        allowedKinds === null || allowedKinds.length === 0
            ? ALL_CUSTOM_REVIEW_KINDS
            : ALL_CUSTOM_REVIEW_KINDS.filter((kind) =>
                  allowedKinds.includes(kind),
              );

    if (chosen.length === ALL_CUSTOM_REVIEW_KINDS.length) {
        return 'All kinds';
    }

    const words = chosen.map((kind) => KIND_WORDS[kind]);

    return words.length === 1 ? `${words[0]} only` : words.join(' + ');
}

/**
 * The collections' own words for a set of kinds, joined as the labels join
 * them, without "All kinds" or "only". Used to name the kinds a change takes
 * away from a review.
 */
export function reviewKindsNames(
    allowedKinds: CustomReviewKind[] | null,
): string {
    const chosen =
        allowedKinds === null || allowedKinds.length === 0
            ? ALL_CUSTOM_REVIEW_KINDS
            : ALL_CUSTOM_REVIEW_KINDS.filter((kind) =>
                  allowedKinds.includes(kind),
              );

    return chosen.map((kind) => KIND_WORDS[kind]).join(' + ');
}

/** The status as the learner sees it, capitalised once. */
export function reviewStatusLabel(status: CustomReviewStatusValue): string {
    return status.charAt(0).toUpperCase() + status.slice(1);
}

/** What a status means, in the words the page shows under the control. */
export function reviewStatusExplanation(
    status: CustomReviewStatusValue,
): string {
    switch (status) {
        case 'empty':
            return 'Empty: nothing in it yet.';
        case 'draft':
            return 'Draft: still being built.';
        case 'finished':
            return 'Finished: ready to practise.';
    }
}

/** What still stands between a review and practice, in the server's words. */
const PRACTICE_NEEDS_ITEMS = 'Add items to use this review.';
const PRACTICE_NEEDS_FINISHING = 'Mark this review Finished to practise it.';
const PRACTICE_NOT_AVAILABLE = 'Its items are unavailable right now.';

/** "Start practice · 26 items", naming what the attempt would hold. */
function reviewStartLabel(count: number): string {
    return `Start practice · ${reviewItemCountLabel(count)}`;
}

/** What still stands in the way, or null when nothing does. */
function practiceNote(
    status: CustomReviewStatusValue,
    hasEligibleItem: boolean,
): string | null {
    switch (status) {
        case 'empty':
            return PRACTICE_NEEDS_ITEMS;
        case 'draft':
            return PRACTICE_NEEDS_FINISHING;
        case 'finished':
            return hasEligibleItem ? null : PRACTICE_NOT_AVAILABLE;
    }
}

/**
 * What the practice card says about a review in this state, answered the way
 * `App\Support\CustomReviewPractice` answers it: Finished with at least one
 * item usable right now, and never while an attempt is running.
 *
 * The review's page keeps its own copy of this, because the learner's status
 * move answers on the spot while the page's props only change with the next
 * load. Everything that belongs to an attempt rather than the status — how
 * many items are eligible, and whether one is running — is taken as it came
 * from the server.
 */
export function reviewPracticeFor(
    reviewId: number,
    status: CustomReviewStatusValue,
    base: CustomReviewPracticeData,
): CustomReviewPracticeData {
    const hasEligibleItem = base.eligible_count > 0;
    const canStart = status === 'finished' && hasEligibleItem;
    const ready = canStart && !base.in_progress;

    return {
        ...base,
        can_start: canStart,
        start_label: ready ? reviewStartLabel(base.eligible_count) : null,
        start_url: ready ? attemptStore.url(reviewId) : null,
        note: practiceNote(status, hasEligibleItem),
    };
}

/**
 * A listing card as it stands the moment the server accepts the learner's
 * status move: the new status, and the practice line answered the way
 * `App\Support\CustomReviewPractice` answers it.
 *
 * The listing reads itself again right after the move, so counts, filters and
 * eligibility settle from the server as well — but that round trip can be
 * slow or fail, and until it lands the card would still show the practice of
 * the status the learner just left behind. Answering it here keeps the card
 * honest in the meantime, with no second fact invented: only what the status
 * decides is recomputed, everything else is taken as the server sent it.
 */
export function reviewCardAfterStatus(
    card: CustomReviewCardData,
    review: CustomReviewSummary,
): CustomReviewCardData {
    const practice = reviewPracticeFor(card.id, review.status, {
        can_start: card.can_start,
        eligible_count: card.eligible_count,
        start_label: card.start_label,
        start_url: card.start_url,
        in_progress: card.in_progress,
        resume_url: card.resume_url,
        note: card.practice_note,
    });

    return {
        ...card,
        status: review.status,
        status_label: review.status_label,
        item_count: review.item_count,
        item_count_label: review.item_count_label,
        too_many_items: review.too_many_items,
        too_many_label: review.too_many_label,
        can_start: practice.can_start,
        start_label: practice.start_label,
        start_url: practice.start_url,
        practice_note: practice.note,
    };
}

/** Why an Empty review cannot be marked finished, said once for both sides. */
export const REVIEW_EMPTY_REASON =
    'Add items before marking this review finished.';

/**
 * What the page of a review that has just lost its last item says instead of
 * the fresh-empty words: the items were here, and something took them away.
 */
export const REVIEW_EMPTIED_NOTE =
    'This review no longer has items. Add items to use it again.';

/** The badge on an item whose every session is archived. */
export const NOT_AVAILABLE_LABEL = 'Not available right now';

/** Why an archived item still sits in the review, and what brings it back. */
export const ARCHIVED_ITEM_NOTE =
    'This item is in an archived session. It will come back when the session is restored.';

/** The badge on a past attempt's item whose item no longer exists. */
export const DELETED_LABEL = 'Deleted';

/** Why a deleted item is still read in a past attempt, and why it opens nowhere. */
export const DELETED_ITEM_NOTE =
    'This item was deleted from your collections. It is kept here for your history.';

/** The delete confirmation's title, naming the review it is about. */
export function reviewDeleteTitle(name: string): string {
    return `Delete ${name}?`;
}

/**
 * The delete confirmation's own words: what goes for good, what stays where it
 * is, and that nothing brings the review back.
 */
export const REVIEW_DELETE_WARNING =
    'The review goes for good, with the list of items it gathered. Your items stay in their collections, in their sessions and in any other review that holds them. This cannot be undone.';

/**
 * The confirmation's line about the attempts that go with the review. Nothing
 * is said about history when the review never got any.
 */
export function reviewDeleteAttemptsLabel(count: number): string {
    return count === 0
        ? ''
        : `This will also delete its ${count} ${count === 1 ? 'attempt' : 'attempts'}.`;
}

/** What identifies a review after one of its fields is saved. */
export interface ReviewMarker extends AutoSaveMarker {
    review: CustomReviewSummary;
}

/** The name on screen, as it travels to the server. */
export interface ReviewNameSnapshot {
    name: string;
}

/** The description on screen, as it travels to the server. */
export interface ReviewDescriptionSnapshot {
    description: string;
}

/** Laravel lists validation mistakes per field as one or more messages. */
function firstError(values: Record<string, unknown>): Record<string, string> {
    const errors: Record<string, string> = {};

    for (const [field, value] of Object.entries(values)) {
        if (typeof value === 'string' && value !== '') {
            errors[field] = value;
        } else if (
            Array.isArray(value) &&
            typeof value[0] === 'string' &&
            value[0] !== ''
        ) {
            errors[field] = value[0];
        }
    }

    return errors;
}

/** Sends one field, and reads the review as the server saved it. */
async function saveReviewField(
    reviewId: number,
    field: { name: string } | { description: string },
    keepalive: boolean,
): Promise<AutoSaveOutcome<ReviewMarker>> {
    const response = await jsonRequest(reviewUpdate.url(reviewId), {
        method: 'PUT',
        body: JSON.stringify(field),
        keepalive,
    });

    if (response.status === 200) {
        const body = (await response.json()) as ReviewMarker;

        return {
            outcome: 'saved',
            saved: body,
            savedAt: new Date().toISOString(),
        };
    }

    if (response.status === 422) {
        const body = (await response.json()) as {
            errors?: Record<string, unknown>;
        };

        return { outcome: 'invalid', errors: firstError(body.errors ?? {}) };
    }

    return { outcome: 'failed' };
}

/**
 * The name save the page's autosave rules run. The field is sent on its own,
 * so a refused name never holds back a description that can be saved.
 */
export function createReviewNameSaver(
    reviewId: number,
): AutoSaveFunction<ReviewNameSnapshot, ReviewMarker> {
    return (request, options) =>
        saveReviewField(
            reviewId,
            { name: request.name },
            options?.keepalive ?? false,
        );
}

/** The description save, sent apart from the name for the same reason. */
export function createReviewDescriptionSaver(
    reviewId: number,
): AutoSaveFunction<ReviewDescriptionSnapshot, ReviewMarker> {
    return (request, options) =>
        saveReviewField(
            reviewId,
            { description: request.description },
            options?.keepalive ?? false,
        );
}

/**
 * The learner's own Draft-or-Finished move. Only the review's items decide
 * whether it can be made, so a refusal arrives with the server's own words.
 */
export async function updateReviewStatus(
    reviewId: number,
    status: 'draft' | 'finished',
): Promise<CustomReviewSummary> {
    const response = await jsonRequest(reviewStatus.url(reviewId), {
        method: 'PUT',
        body: JSON.stringify({ status }),
    });

    if (response.status === 200) {
        const body = (await response.json()) as {
            review: CustomReviewSummary;
        };

        return body.review;
    }

    if (response.status === 422) {
        const body = (await response.json()) as {
            errors?: Record<string, unknown>;
        };
        const errors = firstError(body.errors ?? {});

        throw new Error(
            errors.status ?? 'This review could not be moved just now.',
        );
    }

    throw new Error('This review could not be moved just now.');
}

/**
 * The learner's kinds choice, saved whole. Turning off a kind the review still
 * holds is refused with the items to remove first, which arrives as one
 * message; turning a kind on is always allowed.
 */
export async function updateReviewKinds(
    reviewId: number,
    kinds: CustomReviewKind[],
): Promise<CustomReviewSummary> {
    const response = await jsonRequest(reviewKinds.url(reviewId), {
        method: 'PUT',
        body: JSON.stringify({ kinds }),
    });

    if (response.status === 200) {
        const body = (await response.json()) as {
            review: CustomReviewSummary;
        };

        return body.review;
    }

    if (response.status === 422) {
        const body = (await response.json()) as {
            errors?: Record<string, unknown>;
        };
        const errors = firstError(body.errors ?? {});

        throw new Error(
            errors.kinds ?? 'These kinds could not be saved just now.',
        );
    }

    throw new Error('These kinds could not be saved just now.');
}

/**
 * One page of a review's attempt history, newest first, for Load more.
 * Read-only: reading the history changes nothing about any attempt.
 */
export async function loadAttemptHistory(
    reviewId: number,
    page: number,
): Promise<CustomReviewAttemptPageData> {
    const response = await jsonRequest(
        attemptIndex.url(reviewId, { query: { page } }),
    );

    if (!response.ok) {
        throw new Error(
            `Loading the attempt history failed (${response.status}).`,
        );
    }

    return (await response.json()) as CustomReviewAttemptPageData;
}

/**
 * One add request, answered by the server's own decision. Used on its own
 * when a page has already settled where the items go — the Undo of a removal
 * puts them back in the review it just named.
 */
export async function sendAddToReview(
    kind: CustomReviewKind,
    identities: string[],
    options: { review?: number; confirmed?: boolean } = {},
): Promise<AddReviewAnswer> {
    const response = await jsonRequest(reviewItemsStore.url(), {
        method: 'POST',
        body: JSON.stringify({
            kind,
            identities,
            review: options.review ?? null,
            confirmed: options.confirmed === true,
        }),
    });

    if (!response.ok) {
        throw new Error(`Adding to a review failed (${response.status}).`);
    }

    return (await response.json()) as AddReviewAnswer;
}

/**
 * Adds the chosen items where they belong, asking only when the server asks.
 *
 * Never throws: the caller gets `added` with what changed, `cancelled` when
 * nothing was written and nothing more is asked — a question turned down or a
 * refusal already shown — and `failed` when the request did not go through,
 * the case a list answers by keeping the selection and offering a way to try
 * again.
 */
export async function addItemsToReview(
    kind: CustomReviewKind,
    identities: string[],
): Promise<AddReviewOutcome> {
    const add: Waiting = { kind, identities, reviewId: null, settle: null };

    settleCancelled();
    waiting = add;

    return send(add, () =>
        sendAddToReview(kind, identities, {
            review: reviewTarget.value?.id,
        }),
    );
}

/** The picker's answer: the review the learner named, asked again in full. */
export function chooseReview(reviewId: number): void {
    const add = waiting;

    if (add === null) {
        return;
    }

    asking.value = '';
    add.reviewId = reviewId;

    void reply(add, () =>
        sendAddToReview(add.kind, add.identities, { review: reviewId }),
    );
}

/** The warning's Continue: the very same add, now confirmed. */
export function confirmAddSize(): void {
    const add = waiting;

    if (add === null) {
        return;
    }

    asking.value = '';

    void reply(add, () =>
        sendAddToReview(add.kind, add.identities, {
            review: add.reviewId ?? undefined,
            confirmed: true,
        }),
    );
}

/** Either question turned down: nothing is added, and nothing is said. */
export function cancelAdd(): void {
    settleCancelled();
    close();
}

/** Takes the chosen items out of a review again. */
export async function removeItemsFromReview(
    reviewId: number,
    kind: CustomReviewKind,
    identities: string[],
): Promise<RemoveReviewResult> {
    const response = await jsonRequest(reviewItemsDestroy.url(reviewId), {
        method: 'DELETE',
        body: JSON.stringify({ kind, identities }),
    });

    if (!response.ok) {
        throw new Error(
            `Removing from the review failed (${response.status}).`,
        );
    }

    return (await response.json()) as RemoveReviewResult;
}

/** Empties a review. The page asks for confirmation before calling this. */
export async function clearReview(reviewId: number): Promise<number> {
    const response = await jsonRequest(reviewClear.url(reviewId), {
        method: 'POST',
    });

    if (!response.ok) {
        throw new Error(`Clearing the review failed (${response.status}).`);
    }

    const result = (await response.json()) as { cleared_count: number };

    return result.cleared_count;
}

/** Sends an add and hands back whatever it came to. */
async function send(
    add: Waiting,
    request: () => Promise<AddReviewAnswer>,
): Promise<AddReviewOutcome> {
    refusalMessage.value = '';

    let answer: AddReviewAnswer;

    try {
        answer = await request();
    } catch {
        finish(add);

        return { status: 'failed' };
    }

    if (answer.outcome === 'added') {
        // The markers on the page follow the review the items went into.
        reviewTarget.value = answer.review;
        finish(add);

        return { status: 'added', answer };
    }

    // Another add has taken the question over since this one was sent, so
    // nothing is asked about this one: its items simply were not added.
    if (waiting !== add) {
        return { status: 'cancelled' };
    }

    // A refusal is a statement, not a question: it is shown as it came, and
    // the caller is told nothing changed without waiting for an answer.
    if (
        answer.outcome === 'refused_maximum' ||
        answer.outcome === 'refused_kind' ||
        answer.outcome === 'refused_missing'
    ) {
        refusalMessage.value = answer.message;
        finish(add);

        return { status: 'cancelled' };
    }

    if (answer.outcome === 'needs_review_choice') {
        reviewChoices.value = answer.reviews;
        asking.value = 'review';
    } else {
        resultingCount.value = answer.resulting_count;
        asking.value = 'size';
    }

    return new Promise<AddReviewOutcome>((settle) => {
        add.settle = settle;
    });
}

/** Carries on with an add the learner has just answered for. */
async function reply(
    add: Waiting,
    request: () => Promise<AddReviewAnswer>,
): Promise<void> {
    const settle = add.settle;
    add.settle = null;

    const outcome = await send(add, request);

    settle?.(outcome);
}

/** Clears both questions, so nothing is left half-asked. */
function close(): void {
    asking.value = '';
    reviewChoices.value = [];
    resultingCount.value = 0;
}

/** The add on screen is over without its answer, so its caller is told. */
function settleCancelled(): void {
    const pending = waiting;

    if (pending === null) {
        return;
    }

    waiting = null;
    pending.settle?.({ status: 'cancelled' });
}

/** An add that has been answered, or that nothing more can be asked about. */
function finish(add: Waiting): void {
    if (waiting !== add) {
        return;
    }

    waiting = null;
    close();
}
