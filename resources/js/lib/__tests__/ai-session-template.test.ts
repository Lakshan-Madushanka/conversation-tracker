import { describe, expect, it } from 'vite-plus/test';
import {
    buildAiQuestionPrompt,
    filterDuplicateQuestions,
    normalizeQuestionHtmlForDuplicate,
    parseAndValidateAiQuestionResponse,
    parseAndValidateAiQuestionResponses,
    parseAndValidateQuestionImportJson,
    resolveImportedTopic,
} from '@/lib/ai-session-template';

function validQuestion() {
    return {
        question_html: 'What do you like to do on weekends?',
        answer_html: 'I usually go to park and meet with my friends.',
        feedback_html: 'Good answer! Watch out for articles and prepositions.',
        feedback: {
            mistake: [
                {
                    text: 'go to park',
                    correction_html: 'go to the park',
                    reason: 'Use "the" before a specific or common place like park.',
                },
            ],
            vocabulary: [
                {
                    text: 'unwind',
                    meaning: 'To relax after a busy week.',
                    example_html: 'I like to unwind on Sundays.',
                },
            ],
            phrase: [
                {
                    text: 'catch up with friends',
                    meaning:
                        'To talk and share news with friends you have not seen recently.',
                    example_html: 'We met for coffee to catch up with friends.',
                },
            ],
            grammar_note: [
                {
                    text: 'Say "meet friends" or "meet up with friends", not "meet with my friends" in casual speech.',
                    key: 'meet up with friends',
                    examples: [
                        'I met up with friends after work.',
                        'We usually meet up with friends on weekends.',
                        'She is meeting up with friends tonight.',
                    ],
                },
            ],
            natural_version:
                'I usually go to the park and catch up with my friends.',
        },
    };
}

function validExportPayload(questions = [validQuestion()]) {
    return {
        topic: 'Shopping',
        topic_tag: 'new',
        questions,
    };
}

describe('buildAiQuestionPrompt', () => {
    it('returns the updated interactive role-play prompt with the strict export schema', () => {
        const prompt = buildAiQuestionPrompt();

        expect(prompt).toContain(
            'English Conversation Tutor — Interactive Role-Play',
        );
        expect(prompt).toContain('STEP 0 — Ask for a Role-Play Topic');
        expect(prompt).toContain('STEP 1 — Start the Role-Play');
        expect(prompt).toContain('question-1.json');
        expect(prompt).toContain('conversation.json');
        expect(prompt).toContain('STEP 4 — STRICT JSON SCHEMA ENFORCEMENT');
        expect(prompt).toContain('"topic"');
        expect(prompt).toContain('"topic_tag"');
        expect(prompt).toContain('"questions"');
        expect(prompt).toContain('"question_html"');
        expect(prompt).toContain('"answer_html"');
        expect(prompt).toContain('"feedback_html"');
        expect(prompt).toContain('"mistake"');
        expect(prompt).toContain('"vocabulary"');
        expect(prompt).toContain('"phrase"');
        expect(prompt).toContain('"grammar_note"');
        expect(prompt).toContain('"natural_version"');
    });
});

describe('parseAndValidateAiQuestionResponse', () => {
    it('parses, validates, escapes HTML, maps fields, and returns the topic update', () => {
        const result = parseAndValidateAiQuestionResponse(
            JSON.stringify(validExportPayload()),
        );

        expect(result.ok).toBe(true);
        if (!result.ok) {
            return;
        }

        expect(result.topicUpdate).toEqual({
            topic: 'Shopping',
            tag: 'new',
        });
        expect(result.data.question_html).toBe(
            '<p>What do you like to do on weekends?</p>',
        );
        expect(result.data.answer_html).toBe(
            '<p>I usually go to park and meet with my friends.</p>',
        );
        expect(result.data.feedback_html).toBe(
            '<p>Good answer! Watch out for articles and prepositions.</p>',
        );
        expect(result.data.feedback.natural_version).toBe(
            '<p>I usually go to the park and catch up with my friends.</p>',
        );

        expect(result.data.feedback.mistake).toHaveLength(1);
        expect(result.data.feedback.mistake[0]?.id).toBeTruthy();
        expect(result.data.feedback.mistake[0]?.text).toBe('go to park');
        expect(result.data.feedback.mistake[0]?.correction_html).toBe(
            'go to the park',
        );

        expect(result.data.feedback.vocabulary).toHaveLength(1);
        expect(result.data.feedback.vocabulary[0]?.id).toBeTruthy();
        expect(result.data.feedback.vocabulary[0]?.text).toBe('unwind');

        expect(result.data.feedback.phrase).toHaveLength(1);
        expect(result.data.feedback.phrase[0]?.id).toBeTruthy();
        expect(result.data.feedback.phrase[0]?.text).toBe(
            'catch up with friends',
        );

        expect(result.data.feedback.grammar_note).toHaveLength(1);
        expect(result.data.feedback.grammar_note[0]?.id).toBeTruthy();
        expect(result.data.feedback.grammar_note[0]?.html).toBe(
            '<p>Say &quot;meet friends&quot; or &quot;<strong>meet up with friends</strong>&quot;, not &quot;meet with my friends&quot; in casual speech.</p>' +
                '<p>Examples:</p><ul>' +
                '<li>I met up with friends after work.</li>' +
                '<li>We usually meet up with friends on weekends.</li>' +
                '<li>She is meeting up with friends tonight.</li>' +
                '</ul>',
        );
    });

    it('rejects a grammar note whose key cannot make a review blank', () => {
        const payload = validExportPayload();
        payload.questions[0]!.feedback.grammar_note[0].key =
            'meet friends or meet up with friends';

        const result = parseAndValidateAiQuestionResponse(
            JSON.stringify(payload),
        );

        expect(result).toEqual({
            ok: false,
            error: 'Item 1: Field "feedback.grammar_note[0].key" must be 1–4 words copied exactly from text and not the whole note.',
        });
    });

    it('rejects the old grammar note shape and missing or malformed examples', () => {
        const oldShape = validExportPayload() as unknown as Record<
            string,
            unknown
        >;
        const oldShapeQuestion = (
            oldShape.questions as Array<Record<string, unknown>>
        )[0]!;
        (oldShapeQuestion.feedback as Record<string, unknown>).grammar_note = [
            { html: 'Use the past simple.' },
        ];
        expect(
            parseAndValidateAiQuestionResponse(JSON.stringify(oldShape)),
        ).toEqual({
            ok: false,
            error: 'Item 1: Unexpected field "feedback.grammar_note[0].html".',
        });

        const missingExamples = validExportPayload() as unknown as Record<
            string,
            unknown
        >;
        const missingExamplesQuestion = (
            missingExamples.questions as Array<Record<string, unknown>>
        )[0]!;
        delete (
            (missingExamplesQuestion.feedback as Record<string, unknown>)
                .grammar_note as Array<Record<string, unknown>>
        )[0]!.examples;
        expect(
            parseAndValidateAiQuestionResponse(JSON.stringify(missingExamples)),
        ).toEqual({
            ok: false,
            error: 'Item 1: Missing required field "feedback.grammar_note[0].examples".',
        });

        const tooManyExamples = validExportPayload();
        tooManyExamples.questions[0]!.feedback.grammar_note[0]!.examples = [
            'One.',
            'Two.',
            'Three.',
            'Four.',
            'Five.',
            'Six.',
        ];
        expect(
            parseAndValidateAiQuestionResponse(JSON.stringify(tooManyExamples)),
        ).toEqual({
            ok: false,
            error: 'Item 1: Field "feedback.grammar_note[0].examples" cannot contain more than 5 items.',
        });
    });

    it('keeps a grammar note plain when it has no examples', () => {
        const payload = validExportPayload();
        payload.questions[0]!.feedback.grammar_note[0]!.examples = [];

        const result = parseAndValidateAiQuestionResponse(
            JSON.stringify(payload),
        );

        expect(result.ok).toBe(true);
        if (!result.ok) {
            return;
        }

        expect(result.data.feedback.grammar_note[0]?.html).toBe(
            '<p>Say &quot;meet friends&quot; or &quot;<strong>meet up with friends</strong>&quot;, not &quot;meet with my friends&quot; in casual speech.</p>',
        );
    });

    it('escapes raw HTML tags in untrusted AI strings', () => {
        const payload = validExportPayload();
        payload.questions[0]!.question_html = '<script>alert(1)</script>Hello?';
        payload.questions[0]!.feedback.mistake[0]!.correction_html =
            '<b>fixed</b>';

        const result = parseAndValidateAiQuestionResponse(
            JSON.stringify(payload),
        );

        expect(result.ok).toBe(true);
        if (!result.ok) {
            return;
        }

        expect(result.data.question_html).toBe(
            '<p>&lt;script&gt;alert(1)&lt;/script&gt;Hello?</p>',
        );
        expect(result.data.feedback.mistake[0]?.correction_html).toBe(
            '&lt;b&gt;fixed&lt;/b&gt;',
        );
    });

    it('accepts empty feedback arrays as required values', () => {
        const payload = validExportPayload([
            {
                question_html: 'How are you?',
                answer_html: 'I am fine.',
                feedback_html: 'Clear and correct.',
                feedback: {
                    mistake: [],
                    vocabulary: [],
                    phrase: [],
                    grammar_note: [],
                    natural_version: 'I am fine.',
                },
            },
        ]);

        const result = parseAndValidateAiQuestionResponses(
            JSON.stringify(payload),
        );

        expect(result.ok).toBe(true);
        if (!result.ok) {
            return;
        }

        expect(result.data[0]?.feedback).toEqual({
            mistake: [],
            vocabulary: [],
            phrase: [],
            grammar_note: [],
            natural_version: '<p>I am fine.</p>',
        });
    });

    it('rejects empty input, code fences, invalid JSON, and non-object roots', () => {
        const emptyResult = parseAndValidateAiQuestionResponse('   ');
        expect(emptyResult.ok).toBe(false);

        const fencedResult =
            parseAndValidateAiQuestionResponse('```json\n{}\n```');
        expect(fencedResult.ok).toBe(false);
        if (!fencedResult.ok) {
            expect(fencedResult.error).toContain('code fences');
        }

        const badJson = parseAndValidateAiQuestionResponse('{ not json }');
        expect(badJson.ok).toBe(false);
        if (!badJson.ok) {
            expect(badJson.error).toContain('Invalid JSON');
        }

        const arrayRoot = parseAndValidateAiQuestionResponse('[]');
        expect(arrayRoot.ok).toBe(false);
        if (!arrayRoot.ok) {
            expect(arrayRoot.error).toContain('JSON object');
        }
    });

    it('rejects the previous flat question format', () => {
        const result = parseAndValidateAiQuestionResponses(
            JSON.stringify(validQuestion()),
        );

        expect(result).toEqual({
            ok: false,
            error: 'Unexpected field "question_html".',
        });
    });

    it('rejects malformed root fields with specific errors', () => {
        const missingTopic = validExportPayload() as Record<string, unknown>;
        delete missingTopic.topic;
        expect(
            parseAndValidateAiQuestionResponses(JSON.stringify(missingTopic)),
        ).toEqual({
            ok: false,
            error: 'Missing required field "topic".',
        });

        const emptyTopic = validExportPayload();
        emptyTopic.topic = '   ';
        expect(
            parseAndValidateAiQuestionResponses(JSON.stringify(emptyTopic)),
        ).toEqual({
            ok: false,
            error: 'Field "topic" cannot be empty.',
        });

        const missingTag = validExportPayload() as Record<string, unknown>;
        delete missingTag.topic_tag;
        expect(
            parseAndValidateAiQuestionResponses(JSON.stringify(missingTag)),
        ).toEqual({
            ok: false,
            error: 'Missing required field "topic_tag".',
        });

        const badTag = validExportPayload();
        badTag.topic_tag = 'renamed';
        expect(
            parseAndValidateAiQuestionResponses(JSON.stringify(badTag)),
        ).toEqual({
            ok: false,
            error: 'Field "topic_tag" must be one of "new", "clarified", or "corrected".',
        });

        const missingQuestions = validExportPayload() as Record<
            string,
            unknown
        >;
        delete missingQuestions.questions;
        expect(
            parseAndValidateAiQuestionResponses(
                JSON.stringify(missingQuestions),
            ),
        ).toEqual({
            ok: false,
            error: 'Missing required field "questions".',
        });

        const badQuestions = validExportPayload() as unknown as Record<
            string,
            unknown
        >;
        badQuestions.questions = {};
        expect(
            parseAndValidateAiQuestionResponses(JSON.stringify(badQuestions)),
        ).toEqual({
            ok: false,
            error: 'Field "questions" must be an array.',
        });

        const emptyQuestions = validExportPayload([]);
        expect(
            parseAndValidateAiQuestionResponses(JSON.stringify(emptyQuestions)),
        ).toEqual({
            ok: false,
            error: 'Field "questions" must contain at least one question.',
        });

        const extraRoot = {
            ...validExportPayload(),
            extra: 'not allowed',
        };
        expect(
            parseAndValidateAiQuestionResponses(JSON.stringify(extraRoot)),
        ).toEqual({
            ok: false,
            error: 'Unexpected field "extra".',
        });
    });

    it('identifies missing or wrongly typed feedback fields accurately', () => {
        const missingQuestion = validExportPayload();
        missingQuestion.questions[0]!.question_html = '   ';
        expect(
            parseAndValidateAiQuestionResponse(JSON.stringify(missingQuestion)),
        ).toEqual({
            ok: false,
            error: 'Item 1: Field "question_html" cannot be empty.',
        });

        const badMistake = validExportPayload() as unknown as Record<
            string,
            unknown
        >;
        const badQuestion = (
            badMistake.questions as Array<Record<string, unknown>>
        )[0]!;
        (badQuestion.feedback as Record<string, unknown>).mistake = [
            { text: 'oops', correction_html: 123, reason: 'why' },
        ];
        expect(
            parseAndValidateAiQuestionResponse(JSON.stringify(badMistake)),
        ).toEqual({
            ok: false,
            error: 'Item 1: Field "feedback.mistake[0].correction_html" must be a string.',
        });

        const missingVocab = validExportPayload() as unknown as Record<
            string,
            unknown
        >;
        const missingVocabQuestion = (
            missingVocab.questions as Array<Record<string, unknown>>
        )[0]!;
        delete (missingVocabQuestion.feedback as Record<string, unknown>)
            .vocabulary;
        expect(
            parseAndValidateAiQuestionResponse(JSON.stringify(missingVocab)),
        ).toEqual({
            ok: false,
            error: 'Item 1: Missing required field "feedback.vocabulary".',
        });

        const badGrammar = validExportPayload() as unknown as Record<
            string,
            unknown
        >;
        const badGrammarQuestion = (
            badGrammar.questions as Array<Record<string, unknown>>
        )[0]!;
        (badGrammarQuestion.feedback as Record<string, unknown>).grammar_note =
            ['plain string instead of object'];
        expect(
            parseAndValidateAiQuestionResponse(JSON.stringify(badGrammar)),
        ).toEqual({
            ok: false,
            error: 'Item 1: Item "feedback.grammar_note[0]" must be an object.',
        });

        const extraQuestionField = validExportPayload();
        (
            extraQuestionField.questions[0] as unknown as Record<
                string,
                unknown
            >
        ).topic = 'not allowed inside a question';
        expect(
            parseAndValidateAiQuestionResponses(
                JSON.stringify(extraQuestionField),
            ),
        ).toEqual({
            ok: false,
            error: 'Item 1: Unexpected field "topic".',
        });
    });
});

describe('parseAndValidateAiQuestionResponses', () => {
    it('parses a cumulative conversation with every question in order', () => {
        const second = validQuestion();
        second.question_html = 'Which shops do you usually visit?';
        second.answer_html = 'I visit cloth shop.';

        const result = parseAndValidateAiQuestionResponses(
            JSON.stringify({
                topic: 'Shopping',
                topic_tag: 'clarified',
                questions: [validQuestion(), second],
            }),
        );

        expect(result.ok).toBe(true);
        if (!result.ok) {
            return;
        }

        expect(result.topicUpdate).toEqual({
            topic: 'Shopping',
            tag: 'clarified',
        });
        expect(result.data).toHaveLength(2);
        expect(result.data[0]?.question_html).toBe(
            '<p>What do you like to do on weekends?</p>',
        );
        expect(result.data[1]?.question_html).toBe(
            '<p>Which shops do you usually visit?</p>',
        );
        expect(result.data[1]?.answer_html).toBe('<p>I visit cloth shop.</p>');
    });

    it('reports the failing question index when an item is invalid', () => {
        const invalidSecond = validQuestion();
        invalidSecond.question_html = '   ';

        expect(
            parseAndValidateAiQuestionResponses(
                JSON.stringify(
                    validExportPayload([validQuestion(), invalidSecond]),
                ),
            ),
        ).toEqual({
            ok: false,
            error: 'Item 2: Field "question_html" cannot be empty.',
        });

        expect(
            parseAndValidateAiQuestionResponses(
                JSON.stringify(validExportPayload(['not an object' as never])),
            ),
        ).toEqual({
            ok: false,
            error: 'Item 1: Each question must be a JSON object ({ ... }).',
        });
    });

    it('requires exactly one question when using the single-response parser', () => {
        const second = validQuestion();
        second.question_html = 'What else?';

        expect(
            parseAndValidateAiQuestionResponse(
                JSON.stringify(validExportPayload([validQuestion(), second])),
            ),
        ).toEqual({
            ok: false,
            error: 'The export must contain exactly one question.',
        });
    });
});

describe('parseAndValidateQuestionImportJson', () => {
    it('parses a multi-question session export for session-wide import', () => {
        const second = validQuestion();
        second.question_html = 'Where did you go yesterday?';

        const result = parseAndValidateQuestionImportJson(
            JSON.stringify(validExportPayload([validQuestion(), second])),
        );

        expect(result.ok).toBe(true);
        if (!result.ok) {
            return;
        }

        expect(result.data).toHaveLength(2);
        expect(result.topicUpdate).toEqual({ topic: 'Shopping', tag: 'new' });
    });

    it('accepts a bare question object for single-question import', () => {
        const result = parseAndValidateQuestionImportJson(
            JSON.stringify(validQuestion()),
            true,
        );

        expect(result.ok).toBe(true);
        if (!result.ok) {
            return;
        }

        expect(result.data).toHaveLength(1);
        expect(result.data[0]?.question_html).toBe(
            '<p>What do you like to do on weekends?</p>',
        );
        expect(result.topicUpdate).toBeUndefined();
    });

    it('rejects a wrapper holding more than one question in single mode', () => {
        const second = validQuestion();
        second.question_html = 'What else?';

        const result = parseAndValidateQuestionImportJson(
            JSON.stringify(validExportPayload([validQuestion(), second])),
            true,
        );

        expect(result).toEqual({
            ok: false,
            error: 'Single-question parsing accepts exactly one question, but the JSON contains 2.',
        });
    });

    it('rejects a bare question object for session-wide import', () => {
        const result = parseAndValidateQuestionImportJson(
            JSON.stringify(validQuestion()),
        );

        expect(result.ok).toBe(false);
    });
});

describe('duplicate question filtering', () => {
    const parsedQuestion = {
        question_html: '<p>What do you like to do on weekends?</p>',
        answer_html: '<p>I usually go to the park.</p>',
        feedback_html: '',
        feedback: {
            mistake: [],
            vocabulary: [],
            phrase: [],
            grammar_note: [],
            natural_version: '',
        },
    };

    it('normalizes rich text so formatting and case differences match', () => {
        expect(
            normalizeQuestionHtmlForDuplicate(
                '<p>  What do you like   to do on weekends? </p>',
            ),
        ).toBe('what do you like to do on weekends?');
    });

    it('drops existing duplicates and repeats within the same batch', () => {
        const other = {
            ...parsedQuestion,
            question_html: '<p>Did you enjoy the trip?</p>',
        };

        const result = filterDuplicateQuestions(
            [parsedQuestion, other, { ...parsedQuestion }],
            ['<p>WHAT DO YOU LIKE TO DO ON WEEKENDS?</p>', ''],
        );

        expect(result.items).toEqual([other]);
        expect(result.skippedDuplicates).toBe(2);
    });
});

describe('resolveImportedTopic', () => {
    it('fills the topic when the session has none', () => {
        expect(
            resolveImportedTopic('', { topic: 'Shopping', tag: 'new' }),
        ).toEqual({ ok: true, topicUpdate: { topic: 'Shopping', tag: 'new' } });
    });

    it('leaves a matching topic untouched', () => {
        expect(
            resolveImportedTopic('  shopping ', {
                topic: 'Shopping',
                tag: 'corrected',
            }),
        ).toEqual({ ok: true });
    });

    it('stops the import when the topic differs', () => {
        const result = resolveImportedTopic('Travel', {
            topic: 'Shopping',
            tag: 'new',
        });

        expect(result.ok).toBe(false);
        if (result.ok) {
            return;
        }

        expect(result.error).toContain('Travel');
        expect(result.error).toContain('Shopping');
    });
});
