import { describe, expect, it } from 'vite-plus/test';
import {
    appendSpokenAnswer,
    plainTextToRichText,
    richTextToPlainText,
} from '@/lib/rich-text';

/**
 * What a spoken answer becomes when it is kept.
 *
 * The words come from a model reading a recording, so they are text the app did not
 * write: they are escaped, and they never take the place of what the learner typed.
 */
describe('adding words the learner spoke', () => {
    it('starts the answer when the field was empty', () => {
        expect(appendSpokenAnswer('', 'I would like a soup.')).toBe(
            '<p>I would like a soup.</p>',
        );
        expect(appendSpokenAnswer('<p></p>', 'I would like a soup.')).toBe(
            '<p>I would like a soup.</p>',
        );
    });

    it('keeps what was already typed above the new words', () => {
        expect(
            appendSpokenAnswer(
                '<p>I went to the market.</p>',
                'They had no lemons.',
            ),
        ).toBe('<p>I went to the market.</p><p>They had no lemons.</p>');
    });

    it('holds the model’s words as text, not as markup', () => {
        expect(
            appendSpokenAnswer(
                '',
                '<img src=x onerror=alert(1)> "quoted" & more',
            ),
        ).toBe(
            '<p>&lt;img src=x onerror=alert(1)&gt; &quot;quoted&quot; &amp; more</p>',
        );
    });

    it('leaves the answer alone when nothing was heard', () => {
        expect(appendSpokenAnswer('<p>Kept.</p>', '   ')).toBe('<p>Kept.</p>');
    });
});

describe('mirroring an answer as plain text', () => {
    it('keeps each paragraph as a line the textarea can show', () => {
        expect(
            richTextToPlainText(
                '<p>I went to the market.</p><p>They had <strong>no</strong> lemons.</p>',
            ),
        ).toBe('I went to the market.\nThey had no lemons.');
        expect(richTextToPlainText('<p>First<br>Second</p>')).toBe(
            'First\nSecond',
        );
        expect(richTextToPlainText('<ul><li>One</li><li>Two</li></ul>')).toBe(
            'One\nTwo',
        );
    });

    it('treats an empty editor as an empty textarea', () => {
        expect(richTextToPlainText('')).toBe('');
        expect(richTextToPlainText('<p><br></p>')).toBe('');
    });

    it('writes plain lines back as escaped paragraphs', () => {
        expect(plainTextToRichText('I said "soup".\n\nNo bread.')).toBe(
            '<p>I said &quot;soup&quot;.</p><p><br></p><p>No bread.</p>',
        );
        expect(plainTextToRichText('')).toBe('');
        expect(
            richTextToPlainText(
                plainTextToRichText('  Two spaces\n<tag> & more  '),
            ),
        ).toBe('  Two spaces\n<tag> & more  ');
    });
});
