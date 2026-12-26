/**
 * The AI's answer as the editor's overall remark and five boxes hold it.
 *
 * The words come from a model reading the learner's answer, so they arrive the way
 * anything untrusted does: a formatted column is written as escaped markup, and
 * every row is built by the box's own row builder so the table still reads, edits
 * and saves it as its own. What the model was asked for lives on the server
 * (`App\Actions\Ai\AutofillQuestionFeedback`); this only places the answer.
 */

import { newNote } from '@/lib/feedback';
import { newMistakeEntry } from '@/lib/mistakes';
import { newPhraseEntry } from '@/lib/phrases';
import { escapeHtml } from '@/lib/rich-text';
import { newVocabularyEntry } from '@/lib/vocabulary';
import type { AiFeedbackResult, FeedbackValues } from '@/types';

/** The model's overall remark, as the question's overall feedback field holds it. */
export function overallFeedbackFromAi(result: AiFeedbackResult): string {
    return spokenParagraph(result.overall_feedback ?? '');
}

export function feedbackFromAi(result: AiFeedbackResult): FeedbackValues {
    return {
        mistake: result.mistakes.map((row) =>
            newMistakeEntry({
                text: row.original,
                correction_html: escapeHtml(row.correction),
                reason: row.reason,
            }),
        ),
        vocabulary: result.vocabulary.map((row) =>
            newVocabularyEntry({
                text: row.word,
                meaning: row.meaning,
                example_html: escapeHtml(row.example),
            }),
        ),
        phrase: result.phrases.map((row) =>
            newPhraseEntry({
                text: row.phrase,
                meaning: row.meaning,
                example_html: escapeHtml(row.example),
            }),
        ),
        grammar_note: result.grammar_notes.map((note) => ({
            ...newNote(note.html),
            needsBold: note.needs_bold,
        })),
        natural_version: spokenParagraph(result.natural_version),
    };
}

/** The model's prose as one paragraph, so the natural version opens as text. */
function spokenParagraph(text: string): string {
    const words = text.trim();

    return words === '' ? '' : `<p>${escapeHtml(words)}</p>`;
}
