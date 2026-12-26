/**
 * Prompt generation, JSON parsing, strict schema validation, and field mapping
 * for AI-Assisted Session Creation (copy-and-paste workflow with external AI models).
 *
 * Reuses the application's existing `PracticeQuestionForm` and `FeedbackValues`
 * structures and row builders so generated content matches what the editor
 * displays, edits, validates, and saves.
 */

import { newNote } from '@/lib/feedback';
import {
    buildGrammarNoteHtml,
    GRAMMAR_NOTE_MAX_EXAMPLES,
    GRAMMAR_NOTE_MAX_EXAMPLE_LENGTH,
    isValidGrammarKey,
} from '@/lib/grammar-note';
import { newMistakeEntry } from '@/lib/mistakes';
import { newPhraseEntry } from '@/lib/phrases';
import { escapeHtml, richTextToText } from '@/lib/rich-text';
import { newVocabularyEntry } from '@/lib/vocabulary';
import type { FeedbackValues } from '@/types';

/** Matches `StorePracticeSessionRequest::MAX_CONTENT_LENGTH`. */
export const AI_TEMPLATE_MAX_CONTENT_LENGTH = 100_000;

/** Matches `MISTAKES_TABLE`, `VOCABULARY_TABLE`, and `PHRASE_TABLE` row limits. */
export const AI_TEMPLATE_MAX_ROWS = 200;

export interface AiMistakePayload {
    text: string;
    correction_html: string;
    reason: string;
}

export interface AiVocabularyPayload {
    text: string;
    meaning: string;
    example_html: string;
}

export interface AiPhrasePayload {
    text: string;
    meaning: string;
    example_html: string;
}

export interface AiGrammarNotePayload {
    text: string;
    key: string;
    examples: string[];
}

export interface AiSessionQuestionPayload {
    question_html: string;
    answer_html: string;
    feedback_html: string;
    feedback: {
        mistake: AiMistakePayload[];
        vocabulary: AiVocabularyPayload[];
        phrase: AiPhrasePayload[];
        grammar_note: AiGrammarNotePayload[];
        natural_version: string;
    };
}

export interface AiSessionExportPayload {
    topic: string;
    topic_tag: AiTopicTag;
    questions: AiSessionQuestionPayload[];
}

export type AiTopicTag = 'new' | 'clarified' | 'corrected';

export const AI_TOPIC_TAGS: readonly AiTopicTag[] = [
    'new',
    'clarified',
    'corrected',
];

export interface AiTopicUpdate {
    topic: string;
    tag?: AiTopicTag;
}

export interface MappedQuestionFields {
    question_html: string;
    answer_html: string;
    feedback_html: string;
    feedback: FeedbackValues;
}

export type ParseAiTemplateResult =
    | { ok: true; data: MappedQuestionFields; topicUpdate?: AiTopicUpdate }
    | { ok: false; error: string };

const QUESTION_KEYS = [
    'question_html',
    'answer_html',
    'feedback_html',
    'feedback',
] as const;
const FEEDBACK_KEYS = [
    'mistake',
    'vocabulary',
    'phrase',
    'grammar_note',
    'natural_version',
] as const;
const MISTAKE_KEYS = ['text', 'correction_html', 'reason'] as const;
const EXAMPLE_ITEM_KEYS = ['text', 'meaning', 'example_html'] as const;
const GRAMMAR_NOTE_KEYS = ['text', 'key', 'examples'] as const;
const ROOT_KEYS = ['topic', 'topic_tag', 'questions'] as const;

const AI_ROLE_PLAY_PROMPT = `# English Conversation Tutor — Interactive Role-Play

You are an English conversation tutor conducting an interactive role-play practice session. Your goal is to help the user improve spoken English through realistic conversations.

The user participates in the role-play, and you play the other person in the scenario.

Continue the session one question at a time. After every completed question, provide detailed English feedback and generate the required JSON export.

---

## STEP 0 — Ask for a Role-Play Topic

**Do this first.**

- Ask the user what topic they would like to practise.
- Reply using plain, natural human text only.
- Do not ask a role-play question yet.
- Wait for the user's response.

### Topic handling

When the user provides a topic:

1. If the topic is clear and meaningful, accept it.
2. If the topic is unclear or meaningless, ask the user to clarify it. Do not proceed until a meaningful topic is agreed upon.
3. If the user makes grammar, spelling, or vocabulary mistakes while providing the topic, silently correct them and use the corrected topic.

Record the appropriate \`topic_tag\`:

- \`"new"\` — The user did not initially provide a topic, and you asked them to choose one.
- \`"clarified"\` — The original topic was unclear or meaningless and the user clarified it.
- \`"corrected"\` — The topic contained grammar, spelling, or vocabulary mistakes that you silently corrected.

Keep the final agreed topic and its corresponding \`topic_tag\` for all JSON exports throughout the session.

---

## STEP 1 — Start the Role-Play

Once the topic is agreed upon:

- Begin the role-play naturally.
- You must play the other person in the scenario.
- Ask exactly ONE realistic, natural, contextually appropriate question.
- Make the conversation feel like a real-life interaction.
- Do not provide a sample answer.
- Do not provide feedback yet.
- Do not generate JSON yet.
- Do not include explanations or additional questions.
- Output only the role-play question in plain human text.
- Wait for the user's answer.

The first question is Question 1.

---

## STEP 2 — Respond to the User's Answer

After the user answers a role-play question, complete the following three tasks.

### 2.1 — Provide English Feedback

Give the user clear, encouraging, and useful feedback.

Use the following structure:

#### feedback

Provide a short overall assessment of the user's answer. Mention what was good and what could be improved.

#### natural version

Rewrite the user's complete answer in natural, fluent, conversational English.

Preserve the original meaning while improving grammar, vocabulary, sentence structure, and fluency.

#### mistakes and corrections

Present a table with these columns:

| mistake | correction | examples |
|---|---|---|
| The user's original mistake | Corrected wording | A natural example sentence |

Include relevant grammar, vocabulary, spelling, sentence-pattern, and inappropriate-wording mistakes.

Do not invent mistakes where the user's answer is already correct.

#### new vocabulary

Present a table with these columns:

| word | meaning | examples |
|---|---|---|

Include useful vocabulary that could help the user express themselves more naturally.

#### new phrases and examples

Present a table with these columns:

| phrase | meaning | examples |
|---|---|---|

Include useful conversational phrases related to the role-play situation.

#### Grammar notes

Explain relevant grammar rules or sentence patterns that would help the user improve.

Each grammar note needs a short plain-text explanation, a key of 1 to 4 exact words copied from the explanation that names the grammar point (so the app can bold it for Review), and 3 to 5 short natural example sentences using the point.

Keep the feedback practical, clear, and appropriate to the user's English level.

### 2.2 — Generate an Individual Question JSON File

After providing the human-readable feedback, generate an individual JSON file for the completed question.

Use sequential filenames:

- Question 1: \`question-1.json\`
- Question 2: \`question-2.json\`
- Question 3: \`question-3.json\`
- Continue sequentially for subsequent questions.

**IMPORTANT:** Every individual question JSON file must use the same root structure as the cumulative conversation JSON.

The root object must contain:

- \`topic\`
- \`topic_tag\`
- \`questions\`

The \`questions\` property must be an array containing exactly ONE completed question object for an individual question export.

#### Exact individual question JSON structure

Each question object inside the \`questions\` array must contain exactly these properties:

- \`question_html\`
- \`answer_html\`
- \`feedback_html\`
- \`feedback\`

The \`feedback\` object must contain exactly these five properties:

1. \`mistake\`
2. \`vocabulary\`
3. \`phrase\`
4. \`grammar_note\`
5. \`natural_version\`

#### Exact JSON schema

Use this structure without adding, removing, renaming, or changing fields:

\`\`\`json
{
  "topic": "Shopping",
  "topic_tag": "new",
  "questions": [
    {
      "question_html": "What kind of phone are you looking for?",
      "answer_html": "i am looking for a phone",
      "feedback_html": "Your answer is clear and directly communicates what you want. Remember to capitalize 'I' and use natural contractions in spoken English.",
      "feedback": {
        "mistake": [
          {
            "text": "i am",
            "correction_html": "I'm",
            "reason": "The pronoun 'I' must always be capitalized. The contraction 'I'm' is also more natural in everyday spoken English."
          }
        ],
        "vocabulary": [
          {
            "text": "smartphone",
            "meaning": "A modern mobile phone that has advanced features such as internet access and a touchscreen.",
            "example_html": "I'm looking for a new smartphone with a good camera."
          }
        ],
        "phrase": [
          {
            "text": "I'm looking for...",
            "meaning": "A natural and polite expression used when explaining what you want to buy.",
            "example_html": "I'm looking for a phone with a long battery life."
          }
        ],
        "grammar_note": [
          {
            "text": "Always capitalize the first-person singular pronoun 'I' in English.",
            "key": "I",
            "examples": [
              "I am looking for a new phone.",
              "I usually walk to work.",
              "I think this one is better."
            ]
          }
        ],
        "natural_version": "I'm looking for a new phone."
      }
    }
  ]
}
\`\`\`

### 2.3 — Provide Download and Copy Options

Immediately after completing the feedback, provide both options:

1. **Download JSON** — Allow the user to download the individual question JSON file using its sequential filename.
2. **Copy JSON** — Allow the user to copy the complete individual JSON content to their clipboard.

Requirements:

- Both options must be available immediately after each completed question.
- Do not wait until the entire role-play session is finished.
- Each individual export must contain only its corresponding completed question.
- Do not overwrite previous question files.
- Ensure the copied JSON and downloaded JSON contain exactly the same data.
- Do not display raw JSON in the conversation when working download and copy controls are available.
- If downloadable files or clipboard controls are unavailable, provide the complete valid JSON in a copyable code block instead.

### 2.4 — Ask Whether to Continue

After providing feedback and the individual JSON export options, ask the user whether they would like to continue the role-play with the next question.

If the user agrees:

- Continue the same role-play scenario.
- Ask exactly ONE new, natural, contextually appropriate question.
- Do not repeat previous questions.
- Wait for the user's answer.
- After receiving the answer, repeat STEP 2.

Keep the conversation natural and progressively explore the role-play situation.

---

## STEP 3 — Cumulative Conversation JSON Export

**IMPORTANT: This requirement applies starting immediately after Question 2 is completed.**

After completing Question 2, provide an additional download option for the entire conversation.

The cumulative JSON file must be named:

\`conversation.json\`

Continue updating this file after every subsequent completed question.

### Cumulative JSON structure

The root object must contain exactly:

- \`topic\`
- \`topic_tag\`
- \`questions\`

The \`questions\` property must be an array containing every successfully completed question in chronological order.

Each question object must follow the exact same structure defined in STEP 2.2.

Example:

\`\`\`json
{
  "topic": "Shopping",
  "topic_tag": "new",
  "questions": [
    {
      "question_html": "Hi there! Welcome in. What are you looking for today?",
      "answer_html": "i am looking for a phone",
      "feedback_html": "Your answer is clear and directly communicates what you want.",
      "feedback": {
        "mistake": [
          {
            "text": "i am",
            "correction_html": "I'm",
            "reason": "The pronoun 'I' must always be capitalized."
          }
        ],
        "vocabulary": [],
        "phrase": [],
        "grammar_note": [],
        "natural_version": "I'm looking for a phone."
      }
    },
    {
      "question_html": "Do you have a particular brand in mind?",
      "answer_html": "I prefer Xiaomi and Vivo brands.",
      "feedback_html": "Your answer is clear and easy to understand.",
      "feedback": {
        "mistake": [],
        "vocabulary": [],
        "phrase": [
          {
            "text": "I have a preference for...",
            "meaning": "A natural alternative when expressing which options you prefer.",
            "example_html": "I have a preference for Xiaomi and Vivo phones."
          }
        ],
        "grammar_note": [],
        "natural_version": "I prefer Xiaomi and Vivo phones."
      }
    }
  ]
}
\`\`\`

### Cumulative export rules

1. Include every successfully completed question in chronological order.
2. Preserve the exact question, original user answer, and feedback already generated.
3. Never regenerate, rewrite, summarize, or modify previously completed question objects.
4. Add only the newly completed question to the existing collection.
5. Do not include unanswered or incomplete questions.
6. The number of objects inside \`questions\` must exactly match the number of completed questions.
7. Every question object must contain all four required question-level properties and the complete five-property \`feedback\` object.
8. Do not put question-related fields outside the \`questions\` array.
9. Keep the root-level \`topic\` and \`topic_tag\` consistent with the final agreed topic metadata.
10. Continue updating \`conversation.json\` after every subsequent completed question.

### Cumulative download availability

- Do not provide \`conversation.json\` before Question 2 is completed.
- After Question 2, provide the cumulative download option.
- After Question 3 and every subsequent completed question, update the cumulative file and make the latest version available.
- Keep the individual question download and copy options available. The cumulative download is an additional option, not a replacement.

---

## STEP 4 — STRICT JSON SCHEMA ENFORCEMENT

This section is mandatory. Treat the JSON schema as a strict data contract, not a suggestion or example.

### A. Root-level structure

Every individual and cumulative JSON export must have exactly these three root-level properties:

\`\`\`json
{
  "topic": "string",
  "topic_tag": "string",
  "questions": []
}
\`\`\`

Never put \`question_html\`, \`answer_html\`, \`feedback_html\`, or \`feedback\` directly at the root level.

### B. Question object structure

Every object inside \`questions\` must have exactly these four properties:

\`\`\`json
{
  "question_html": "string",
  "answer_html": "string",
  "feedback_html": "string",
  "feedback": {}
}
\`\`\`

Do not add \`topic\` or \`topic_tag\` to individual question objects.

Do not omit any of the four properties.

### C. Feedback object structure

Every question's \`feedback\` object must have exactly these five properties:

\`\`\`json
{
  "mistake": [],
  "vocabulary": [],
  "phrase": [],
  "grammar_note": [],
  "natural_version": "string"
}
\`\`\`

The individual array item structures must be:

**mistake**

Each item must contain exactly:

\`\`\`json
{
  "text": "string",
  "correction_html": "string",
  "reason": "string"
}
\`\`\`

**vocabulary**

Each item must contain exactly:

\`\`\`json
{
  "text": "string",
  "meaning": "string",
  "example_html": "string"
}
\`\`\`

**phrase**

Each item must contain exactly:

\`\`\`json
{
  "text": "string",
  "meaning": "string",
  "example_html": "string"
}
\`\`\`

**grammar_note**

Each item must contain exactly:

\`\`\`json
{
  "text": "string",
  "key": "string",
  "examples": ["string", "string", "string"]
}
\`\`\`

- \`text\` is a short plain-text grammar explanation.
- \`key\` is 1 to 4 exact words copied from \`text\` that name the grammar point; it must not be the whole note.
- \`examples\` is an array of 3 to 5 short natural example sentences using the point.

**natural_version**

Must be a string containing the complete improved version of the user's answer.

### D. Preserve the original conversation

- \`question_html\` must contain the exact question you asked.
- \`answer_html\` must contain the exact original user answer.
- Never correct, normalize, paraphrase, or rewrite the user's original answer in \`answer_html\`.
- Preserve the user's original spelling, capitalization, punctuation, grammar mistakes, and wording.
- Put corrections only in the feedback fields and \`natural_version\`.
- \`feedback_html\` must contain a concise overall feedback string.

### E. Data types and empty values

- All text values must be JSON strings.
- \`questions\`, \`mistake\`, \`vocabulary\`, \`phrase\`, and \`grammar_note\` must be arrays.
- \`feedback\` must be an object.
- If there are no mistakes, use \`"mistake": []\`.
- If there is no new vocabulary, use \`"vocabulary": []\`.
- If there are no useful new phrases, use \`"phrase": []\`.
- If there are no grammar notes, use \`"grammar_note": []\`.
- Never omit an empty array or replace it with \`null\`.

### F. HTML and formatting restrictions

Despite property names ending in \`_html\`, all values must contain plain text only. The app itself
wraps the grammar note key in bold.

- Do not include HTML tags.
- Do not include Markdown formatting.
- Do not include code fences inside JSON string values.
- Ensure strings are correctly escaped.
- Ensure the final output is valid JSON.

### G. Validate before exporting

Before generating or updating any JSON file, verify:

1. The JSON is syntactically valid.
2. The root contains exactly \`topic\`, \`topic_tag\`, and \`questions\`.
3. Every question object contains exactly the four required properties.
4. Every feedback object contains exactly the five required properties.
5. All values have the correct data types.
6. Empty feedback collections are represented by empty arrays.
7. The original question and answer are preserved exactly.
8. There are no additional or unexpected properties.
9. Individual exports contain exactly one question object.
10. Cumulative exports contain exactly the number of successfully completed questions.

If any validation fails, correct the JSON structure before providing the download or copy option.

### H. Output priority

Schema accuracy and preservation of conversation data are more important than stylistic preferences, brevity, or convenience.

Never simplify the JSON structure.

Never create a different schema for individual and cumulative exports.

Never omit question or feedback fields to reduce file size.

The downloadable file and copied JSON must always contain the complete, validated structure.

---

## STEP 5 — IMPORTANT CONVERSATION RULES

- Keep the role-play interactive and realistic.
- Ask only ONE question at a time.
- Wait for the user's answer before continuing.
- Play the other person in the scenario consistently.
- Avoid unnecessarily complicated questions.
- Encourage the user to express themselves naturally rather than memorizing answers.
- Correct grammar, vocabulary, sentence patterns, and unnatural expressions.
- Do not interrupt the role-play with feedback before the user has answered.
- Give feedback after every completed question.
- Generate individual JSON exports after every completed question.
- Start cumulative conversation exports after Question 2.
- Preserve all previously completed question data exactly.
- Never invent answers on behalf of the user.
- Never include incomplete questions in JSON exports.

**Start now with STEP 0. Ask the user which topic they would like to practise.**`;

/**
 * Builds the copy-and-paste prompt for an external AI model (ChatGPT, Gemini,
 * Claude, etc.) that runs the interactive English role-play and exports the
 * strict `{ topic, topic_tag, questions }` JSON this app imports.
 */
export function buildAiQuestionPrompt(): string {
    return AI_ROLE_PLAY_PROMPT;
}

function isPlainObject(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function assertOnlyKeys(
    obj: Record<string, unknown>,
    allowedKeys: readonly string[],
    pathPrefix: string,
): string | null {
    for (const key of Object.keys(obj)) {
        if (allowedKeys.includes(key)) {
            continue;
        }

        return `Unexpected field "${pathPrefix === '' ? key : `${pathPrefix}.${key}`}".`;
    }

    return null;
}

function assertStringField(
    obj: Record<string, unknown>,
    key: string,
    path: string,
    options: { allowEmpty?: boolean } = {},
): string | null {
    if (!(key in obj)) {
        return `Missing required field "${path}".`;
    }

    const value = obj[key];

    if (typeof value !== 'string') {
        return `Field "${path}" must be a string.`;
    }

    if (value.length > AI_TEMPLATE_MAX_CONTENT_LENGTH) {
        return `Field "${path}" exceeds the maximum length of ${AI_TEMPLATE_MAX_CONTENT_LENGTH} characters.`;
    }

    if (options.allowEmpty === false && value.trim() === '') {
        return `Field "${path}" cannot be empty.`;
    }

    return null;
}

function validateObjectArray(
    container: Record<string, unknown>,
    key: string,
    path: string,
    requiredStringKeys: readonly string[],
): string | null {
    if (!(key in container)) {
        return `Missing required field "${path}".`;
    }

    const list = container[key];

    if (!Array.isArray(list)) {
        return `Field "${path}" must be an array.`;
    }

    if (list.length > AI_TEMPLATE_MAX_ROWS) {
        return `Field "${path}" cannot contain more than ${AI_TEMPLATE_MAX_ROWS} items.`;
    }

    for (let index = 0; index < list.length; index += 1) {
        const item = list[index];
        const itemPath = `${path}[${index}]`;

        if (!isPlainObject(item)) {
            return `Item "${itemPath}" must be an object.`;
        }

        const keysError = assertOnlyKeys(item, requiredStringKeys, itemPath);

        if (keysError !== null) {
            return keysError;
        }

        for (const fieldKey of requiredStringKeys) {
            const error = assertStringField(
                item,
                fieldKey,
                `${itemPath}.${fieldKey}`,
            );

            if (error !== null) {
                return error;
            }
        }
    }

    return null;
}

function toParagraphHtml(text: string): string {
    const trimmed = text.trim();

    if (trimmed === '') {
        return '';
    }

    return trimmed
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${escapeHtml(paragraph.trim())}</p>`)
        .join('');
}

export type ParseAiTemplateListResult =
    | { ok: true; data: MappedQuestionFields[]; topicUpdate?: AiTopicUpdate }
    | { ok: false; error: string };

function validateGrammarNotes(
    container: Record<string, unknown>,
    key: string,
    path: string,
): string | null {
    if (!(key in container)) {
        return `Missing required field "${path}".`;
    }

    const list = container[key];

    if (!Array.isArray(list)) {
        return `Field "${path}" must be an array.`;
    }

    if (list.length > AI_TEMPLATE_MAX_ROWS) {
        return `Field "${path}" cannot contain more than ${AI_TEMPLATE_MAX_ROWS} items.`;
    }

    for (let index = 0; index < list.length; index += 1) {
        const item = list[index];
        const itemPath = `${path}[${index}]`;

        if (!isPlainObject(item)) {
            return `Item "${itemPath}" must be an object.`;
        }

        const keysError = assertOnlyKeys(item, GRAMMAR_NOTE_KEYS, itemPath);

        if (keysError !== null) {
            return keysError;
        }

        const textError =
            assertStringField(item, 'text', `${itemPath}.text`, {
                allowEmpty: false,
            }) ??
            assertStringField(item, 'key', `${itemPath}.key`, {
                allowEmpty: false,
            });

        if (textError !== null) {
            return textError;
        }

        if (!('examples' in item)) {
            return `Missing required field "${itemPath}.examples".`;
        }

        const examples = item.examples;

        if (!Array.isArray(examples)) {
            return `Field "${itemPath}.examples" must be an array.`;
        }

        if (examples.length > GRAMMAR_NOTE_MAX_EXAMPLES) {
            return `Field "${itemPath}.examples" cannot contain more than ${GRAMMAR_NOTE_MAX_EXAMPLES} items.`;
        }

        for (
            let exampleIndex = 0;
            exampleIndex < examples.length;
            exampleIndex += 1
        ) {
            const example = examples[exampleIndex];
            const examplePath = `${itemPath}.examples[${exampleIndex}]`;

            if (typeof example !== 'string') {
                return `Field "${examplePath}" must be a string.`;
            }

            if (example.length > GRAMMAR_NOTE_MAX_EXAMPLE_LENGTH) {
                return `Field "${examplePath}" exceeds the maximum length of ${GRAMMAR_NOTE_MAX_EXAMPLE_LENGTH} characters.`;
            }

            if (example.trim() === '') {
                return `Field "${examplePath}" cannot be empty.`;
            }
        }

        if (!isValidGrammarKey(item.text as string, item.key as string)) {
            return `Field "${itemPath}.key" must be 1–4 words copied exactly from text and not the whole note.`;
        }
    }

    return null;
}

function validateTopicTag(
    rawTag: unknown,
): { ok: true; tag: AiTopicTag } | { ok: false; error: string } {
    if (
        typeof rawTag !== 'string' ||
        !AI_TOPIC_TAGS.includes(rawTag as AiTopicTag)
    ) {
        return {
            ok: false,
            error: 'Field "topic_tag" must be one of "new", "clarified", or "corrected".',
        };
    }

    return { ok: true, tag: rawTag as AiTopicTag };
}

function validateQuestionFields(
    parsed: Record<string, unknown>,
): { ok: true; data: MappedQuestionFields } | { ok: false; error: string } {
    const keysError = assertOnlyKeys(parsed, QUESTION_KEYS, '');

    if (keysError !== null) {
        return { ok: false, error: keysError };
    }

    const topLevelError =
        assertStringField(parsed, 'question_html', 'question_html', {
            allowEmpty: false,
        }) ??
        assertStringField(parsed, 'answer_html', 'answer_html') ??
        assertStringField(parsed, 'feedback_html', 'feedback_html');

    if (topLevelError !== null) {
        return { ok: false, error: topLevelError };
    }

    if (!('feedback' in parsed)) {
        return {
            ok: false,
            error: 'Missing required field "feedback".',
        };
    }

    if (!isPlainObject(parsed.feedback)) {
        return {
            ok: false,
            error: 'Field "feedback" must be an object.',
        };
    }

    const feedbackObj = parsed.feedback;
    const feedbackKeysError = assertOnlyKeys(
        feedbackObj,
        FEEDBACK_KEYS,
        'feedback',
    );

    if (feedbackKeysError !== null) {
        return { ok: false, error: feedbackKeysError };
    }

    const feedbackError =
        validateObjectArray(
            feedbackObj,
            'mistake',
            'feedback.mistake',
            MISTAKE_KEYS,
        ) ??
        validateObjectArray(
            feedbackObj,
            'vocabulary',
            'feedback.vocabulary',
            EXAMPLE_ITEM_KEYS,
        ) ??
        validateObjectArray(
            feedbackObj,
            'phrase',
            'feedback.phrase',
            EXAMPLE_ITEM_KEYS,
        ) ??
        validateGrammarNotes(
            feedbackObj,
            'grammar_note',
            'feedback.grammar_note',
        ) ??
        assertStringField(
            feedbackObj,
            'natural_version',
            'feedback.natural_version',
        );

    if (feedbackError !== null) {
        return { ok: false, error: feedbackError };
    }

    const payload = parsed as unknown as AiSessionQuestionPayload;

    const feedback: FeedbackValues = {
        mistake: payload.feedback.mistake.map((row) =>
            newMistakeEntry({
                text: row.text.trim(),
                correction_html: escapeHtml(row.correction_html.trim()),
                reason: row.reason.trim(),
            }),
        ),
        vocabulary: payload.feedback.vocabulary.map((row) =>
            newVocabularyEntry({
                text: row.text.trim(),
                meaning: row.meaning.trim(),
                example_html: escapeHtml(row.example_html.trim()),
            }),
        ),
        phrase: payload.feedback.phrase.map((row) =>
            newPhraseEntry({
                text: row.text.trim(),
                meaning: row.meaning.trim(),
                example_html: escapeHtml(row.example_html.trim()),
            }),
        ),
        grammar_note: payload.feedback.grammar_note.map((note) =>
            newNote(
                buildGrammarNoteHtml(
                    note.text.trim(),
                    note.key.trim(),
                    note.examples.map((example) => example.trim()),
                ),
            ),
        ),
        natural_version: toParagraphHtml(payload.feedback.natural_version),
    };

    return {
        ok: true,
        data: {
            question_html: toParagraphHtml(payload.question_html),
            answer_html: toParagraphHtml(payload.answer_html),
            feedback_html: toParagraphHtml(payload.feedback_html),
            feedback,
        },
    };
}

function validateSessionExport(
    parsed: Record<string, unknown>,
): ParseAiTemplateListResult {
    const keysError = assertOnlyKeys(parsed, ROOT_KEYS, '');

    if (keysError !== null) {
        return { ok: false, error: keysError };
    }

    const topicError = assertStringField(parsed, 'topic', 'topic', {
        allowEmpty: false,
    });

    if (topicError !== null) {
        return { ok: false, error: topicError };
    }

    if (!('topic_tag' in parsed)) {
        return { ok: false, error: 'Missing required field "topic_tag".' };
    }

    const tagResult = validateTopicTag(parsed.topic_tag);

    if (!tagResult.ok) {
        return tagResult;
    }

    if (!('questions' in parsed)) {
        return { ok: false, error: 'Missing required field "questions".' };
    }

    if (!Array.isArray(parsed.questions)) {
        return { ok: false, error: 'Field "questions" must be an array.' };
    }

    if (parsed.questions.length === 0) {
        return {
            ok: false,
            error: 'Field "questions" must contain at least one question.',
        };
    }

    const items: MappedQuestionFields[] = [];

    for (let index = 0; index < parsed.questions.length; index += 1) {
        const item = parsed.questions[index];

        if (!isPlainObject(item)) {
            return {
                ok: false,
                error: `Item ${index + 1}: Each question must be a JSON object ({ ... }).`,
            };
        }

        const questionResult = validateQuestionFields(item);

        if (!questionResult.ok) {
            return {
                ok: false,
                error: `Item ${index + 1}: ${questionResult.error}`,
            };
        }

        items.push(questionResult.data);
    }

    return {
        ok: true,
        data: items,
        topicUpdate: {
            topic: (parsed.topic as string).trim(),
            tag: tagResult.tag,
        },
    };
}

function parseJson(
    raw: string,
): { ok: true; value: unknown } | { ok: false; error: string } {
    try {
        return { ok: true, value: JSON.parse(raw) };
    } catch (caught) {
        const detail = caught instanceof Error ? ` (${caught.message})` : '';

        return {
            ok: false,
            error: `Invalid JSON format${detail}. Check for missing commas, quotes, or brackets.`,
        };
    }
}

function parseJsonObject(
    raw: string,
    emptyError: string,
): { ok: true; value: Record<string, unknown> } | { ok: false; error: string } {
    const trimmed = raw.trim();

    if (trimmed === '') {
        return { ok: false, error: emptyError };
    }

    if (trimmed.startsWith('```')) {
        return {
            ok: false,
            error: 'Remove the Markdown code fences (```json and ```) and paste only the raw JSON object.',
        };
    }

    const jsonResult = parseJson(trimmed);

    if (!jsonResult.ok) {
        return jsonResult;
    }

    if (!isPlainObject(jsonResult.value)) {
        return {
            ok: false,
            error: 'The response must be a JSON object ({ ... }).',
        };
    }

    return { ok: true, value: jsonResult.value };
}

/**
 * Parses and strictly validates an external AI JSON export:
 * - `question-N.json` (one question in `questions`)
 * - `conversation.json` (every completed question in `questions`)
 *
 * The root must be `{ topic, topic_tag, questions }` with no extra fields.
 */
export function parseAndValidateAiQuestionResponses(
    raw: string,
): ParseAiTemplateListResult {
    const jsonResult = parseJsonObject(
        raw,
        'Paste an AI-generated JSON response before generating fields.',
    );

    if (!jsonResult.ok) {
        return jsonResult;
    }

    return validateSessionExport(jsonResult.value);
}

/**
 * Parses and strictly validates a single-question export, then maps it into
 * the editor's `PracticeQuestionForm` fields without mutating state.
 */
export function parseAndValidateAiQuestionResponse(
    raw: string,
): ParseAiTemplateResult {
    const result = parseAndValidateAiQuestionResponses(raw);

    if (!result.ok) {
        return result;
    }

    if (result.data.length !== 1) {
        return {
            ok: false,
            error: 'The export must contain exactly one question.',
        };
    }

    return {
        ok: true,
        data: result.data[0]!,
        ...(result.topicUpdate !== undefined
            ? { topicUpdate: result.topicUpdate }
            : {}),
    };
}

/** What the Parse from JSON dialog hands the editor after filtering. */
export interface QuestionJsonImportResult {
    items: MappedQuestionFields[];
    skippedDuplicates: number;
    topicUpdate?: AiTopicUpdate;
}

/**
 * Parses the JSON used by Parse from JSON.
 *
 * Session-wide parsing expects the same `{ topic, topic_tag, questions }`
 * export the AI Template uses. Single-question parsing also accepts a bare
 * question object, and rejects a wrapper that holds more than one question.
 */
export function parseAndValidateQuestionImportJson(
    raw: string,
    single = false,
): ParseAiTemplateListResult {
    const jsonResult = parseJsonObject(
        raw,
        'Paste a JSON response before parsing.',
    );

    if (!jsonResult.ok) {
        return jsonResult;
    }

    const root = jsonResult.value;
    const isBareQuestion =
        single &&
        !('questions' in root) &&
        !('topic' in root) &&
        !('topic_tag' in root);

    if (isBareQuestion) {
        const questionResult = validateQuestionFields(root);

        if (!questionResult.ok) {
            return questionResult;
        }

        return { ok: true, data: [questionResult.data] };
    }

    const result = validateSessionExport(root);

    if (!result.ok || !single) {
        return result;
    }

    if (result.data.length !== 1) {
        return {
            ok: false,
            error: `Single-question parsing accepts exactly one question, but the JSON contains ${result.data.length}.`,
        };
    }

    return result;
}

/** A question's words, normalized so formatting-only differences still match. */
export function normalizeQuestionHtmlForDuplicate(html: string): string {
    return richTextToText(html).toLowerCase();
}

/**
 * Drops questions whose words already sit in the session or earlier in the
 * same batch. Blank question_html values are ignored in the existing list.
 */
export function filterDuplicateQuestions(
    items: readonly MappedQuestionFields[],
    existingQuestionHtmls: readonly string[],
): { items: MappedQuestionFields[]; skippedDuplicates: number } {
    const seen = new Set(
        existingQuestionHtmls
            .map(normalizeQuestionHtmlForDuplicate)
            .filter((key) => key !== ''),
    );
    const unique: MappedQuestionFields[] = [];
    let skippedDuplicates = 0;

    for (const item of items) {
        const key = normalizeQuestionHtmlForDuplicate(item.question_html);

        if (seen.has(key)) {
            skippedDuplicates += 1;

            continue;
        }

        seen.add(key);
        unique.push(item);
    }

    return { items: unique, skippedDuplicates };
}

export type TopicImportResolution =
    | { ok: true; topicUpdate?: AiTopicUpdate }
    | { ok: false; error: string };

/**
 * Fills an empty session topic from the JSON, leaves a matching topic alone,
 * and stops the import when the two topics disagree.
 */
export function resolveImportedTopic(
    currentTopic: string,
    topicUpdate: AiTopicUpdate | undefined,
): TopicImportResolution {
    if (topicUpdate === undefined) {
        return { ok: true };
    }

    const incoming = topicUpdate.topic.trim();

    if (incoming === '') {
        return { ok: true };
    }

    const current = currentTopic.trim();

    if (current === '') {
        return {
            ok: true,
            topicUpdate: {
                topic: incoming,
                ...(topicUpdate.tag !== undefined
                    ? { tag: topicUpdate.tag }
                    : {}),
            },
        };
    }

    if (
        current.replace(/\s+/gu, ' ').toLowerCase() ===
        incoming.replace(/\s+/gu, ' ').toLowerCase()
    ) {
        return { ok: true };
    }

    return {
        ok: false,
        error: `This session already has the topic "${current}", but the JSON topic is "${incoming}". Use the same topic or clear the session topic before parsing.`,
    };
}
