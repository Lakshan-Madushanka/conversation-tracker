import { describe, expect, it } from 'vite-plus/test';
import { feedbackFromAi, overallFeedbackFromAi } from '@/lib/ai-feedback';
import { emptyFeedbackValues } from '@/lib/feedback';
import type { AiFeedbackResult } from '@/types';

/**
 * What the model's JSON becomes inside the editor's five boxes.
 *
 * The words come from a model rather than from the learner, so the mapping is the
 * place that decides they are text: a formatted column holds escaped markup, and
 * every row is built the way a pasted row is built so the boxes still read, edit
 * and save it as their own.
 */

function answer(overrides: Partial<AiFeedbackResult> = {}): AiFeedbackResult {
    return {
        mistakes: [],
        vocabulary: [],
        phrases: [],
        grammar_notes: [],
        natural_version: '',
        credits_used: '12',
        balance: '234.00000000',
        ...overrides,
    };
}

describe('the boxes the model filled', () => {
    it('puts each row in the box it belongs to, under the columns it names', () => {
        const values = feedbackFromAi(
            answer({
                mistakes: [
                    {
                        original: 'I go yesterday',
                        correction: 'I went yesterday',
                        reason: 'Past tense',
                    },
                ],
                vocabulary: [
                    {
                        word: 'reservation',
                        meaning: 'a booking',
                        example: 'I made a reservation.',
                    },
                ],
                phrases: [
                    {
                        phrase: 'a long way',
                        meaning: 'far away',
                        example: 'It is a long way.',
                    },
                ],
                grammar_notes: [
                    {
                        html: '<p>Say the <strong>past form</strong> of an irregular verb.</p>',
                        needs_bold: false,
                    },
                ],
                natural_version: 'I went there yesterday.',
            }),
        );

        expect(values.mistake[0]).toMatchObject({
            text: 'I go yesterday',
            correction_html: 'I went yesterday',
            reason: 'Past tense',
        });
        expect(values.vocabulary[0]).toMatchObject({
            text: 'reservation',
            meaning: 'a booking',
            example_html: 'I made a reservation.',
        });
        expect(values.phrase[0]).toMatchObject({
            text: 'a long way',
            meaning: 'far away',
            example_html: 'It is a long way.',
        });
        expect(values.grammar_note[0]).toMatchObject({
            html: '<p>Say the <strong>past form</strong> of an irregular verb.</p>',
            needsBold: false,
        });
        expect(values.natural_version).toBe('<p>I went there yesterday.</p>');
    });

    it('leaves a box the model gave nothing to empty', () => {
        expect(feedbackFromAi(answer())).toEqual(emptyFeedbackValues());
    });

    it('holds the model’s words as text, never as markup', () => {
        const values = feedbackFromAi(
            answer({
                mistakes: [
                    {
                        original: 'I <b>go</b>',
                        correction: '<img src=x onerror=alert(1)>',
                        reason: '"quoted" & more',
                    },
                ],
                vocabulary: [
                    {
                        word: 'soup',
                        meaning: 'a <i>dish</i>',
                        example: '<script>alert(1)</script>',
                    },
                ],
                phrases: [
                    {
                        phrase: 'a long way',
                        meaning: '& far',
                        example: 'It is <b>far</b>.',
                    },
                ],
                grammar_notes: [
                    {
                        html: '<p>Use &lt;b&gt;past&lt;/b&gt; tense.</p>',
                        needs_bold: true,
                    },
                ],
                natural_version: 'I would <b>have</b> gone.',
            }),
        );

        // Plain columns keep the learner's own characters; formatted columns are
        // the only place markup is written, and only escaped markup lives there.
        expect(values.mistake[0]).toMatchObject({
            text: 'I <b>go</b>',
            correction_html: '&lt;img src=x onerror=alert(1)&gt;',
            reason: '"quoted" & more',
        });
        expect(values.vocabulary[0]).toMatchObject({
            meaning: 'a <i>dish</i>',
            example_html: '&lt;script&gt;alert(1)&lt;/script&gt;',
        });
        expect(values.phrase[0]).toMatchObject({
            meaning: '& far',
            example_html: 'It is &lt;b&gt;far&lt;/b&gt;.',
        });
        expect(values.grammar_note[0].html).toBe(
            '<p>Use &lt;b&gt;past&lt;/b&gt; tense.</p>',
        );
        expect(values.grammar_note[0].needsBold).toBe(true);
        expect(values.natural_version).toBe(
            '<p>I would &lt;b&gt;have&lt;/b&gt; gone.</p>',
        );
    });

    it('writes the overall remark as escaped words in one paragraph', () => {
        expect(
            overallFeedbackFromAi(
                answer({ overall_feedback: '  I would <b>go</b> again.  ' }),
            ),
        ).toBe('<p>I would &lt;b&gt;go&lt;/b&gt; again.</p>');
        expect(overallFeedbackFromAi(answer())).toBe('');
    });

    it('gives every row an id of its own, as a paste does', () => {
        const values = feedbackFromAi(
            answer({
                vocabulary: [
                    { word: 'soup', meaning: 'a dish', example: '' },
                    { word: 'bread', meaning: 'a loaf', example: '' },
                ],
            }),
        );

        expect(values.vocabulary).toHaveLength(2);
        expect(values.vocabulary[0].id).not.toBe(values.vocabulary[1].id);
    });
});
