import { describe, expect, it } from 'vite-plus/test';
import { speechChunks } from '@/lib/speech/chunks';
import { projectText } from '@/lib/speech/dom';
import { wordAtOffset, wordRanges } from '@/lib/speech/segments';
import {
    defaultVoice,
    englishVoices,
    hasVoiceChoice,
    isEnglishVoice,
    isInternationalVoice,
    resolveVoice,
} from '@/lib/speech/voices';
import {
    isSpeechRate,
    normalizeSpeechRate,
    SPEECH_RATES,
    speechRateLabel,
} from '@/lib/speech/rates';
import type { SpeechVoice } from '@/lib/speech/contract';

function voice(overrides: Partial<SpeechVoice> = {}): SpeechVoice {
    return {
        id: 'voice',
        name: 'Voice',
        lang: 'en-US',
        local: true,
        default: false,
        ...overrides,
    };
}

function element(html: string): HTMLElement {
    const host = document.createElement('div');
    host.innerHTML = html;

    return host;
}

describe('choosing a reading voice', () => {
    it('prefers International English wherever it is in the list', () => {
        const chosen = defaultVoice([
            voice({ id: 'us', name: 'United States', lang: 'en-US' }),
            voice({ id: 'gb', name: 'International', lang: 'en-GB' }),
        ]);

        expect(chosen?.id).toBe('gb');
    });

    it('falls back to another English voice', () => {
        const chosen = defaultVoice([
            voice({ id: 'fr', name: 'French', lang: 'fr-FR' }),
            voice({ id: 'us', name: 'United States', lang: 'en-US' }),
        ]);

        expect(chosen?.id).toBe('us');
    });

    it('has no voice when the device has no English voice', () => {
        expect(defaultVoice([voice({ lang: 'fr-FR' })])).toBeNull();
    });

    it('keeps English voices only, International first', () => {
        const ordered = englishVoices([
            voice({ id: 'au', name: 'Australia', lang: 'en-AU' }),
            voice({ id: 'gb', name: 'International', lang: 'en_GB' }),
            voice({ id: 'fr', name: 'French', lang: 'fr-FR' }),
        ]);

        expect(ordered.map((item) => item.id)).toEqual(['gb', 'au']);
        expect(isEnglishVoice(ordered[0]!)).toBe(true);
        expect(isInternationalVoice(ordered[0]!)).toBe(true);
        expect(isInternationalVoice(ordered[1]!)).toBe(false);
    });
});

describe('resolving the saved voice preference', () => {
    const voices = [
        voice({ id: 'us', name: 'United States', lang: 'en-US' }),
        voice({ id: 'gb', name: 'International', lang: 'en-GB' }),
        voice({ id: 'fr', name: 'French', lang: 'fr-FR' }),
    ];

    it('uses the saved voice while the device still offers it', () => {
        const resolved = resolveVoice(voices, 'us');

        expect(resolved.voice?.id).toBe('us');
        expect(resolved.fallbackNotice).toBeNull();
    });

    it('uses International English when no voice was saved', () => {
        const resolved = resolveVoice(voices, null);

        expect(resolved.voice?.id).toBe('gb');
        expect(resolved.fallbackNotice).toBeNull();
    });

    it('falls back with a plain notice when the saved voice is gone', () => {
        const resolved = resolveVoice(voices, 'deleted-voice');

        expect(resolved.voice?.id).toBe('gb');
        expect(resolved.fallbackNotice).toContain('The voice you chose');
        expect(resolved.fallbackNotice).toContain('International');
    });

    it('says plainly when International English is unavailable', () => {
        const resolved = resolveVoice(
            [voice({ id: 'us', name: 'United States', lang: 'en-US' })],
            null,
        );

        expect(resolved.voice?.id).toBe('us');
        expect(resolved.fallbackNotice).toContain(
            'International English is not available',
        );
    });

    it('has no voice when the device has no English voice', () => {
        const resolved = resolveVoice([voice({ lang: 'fr-FR' })], null);

        expect(resolved.voice).toBeNull();
        expect(resolved.fallbackNotice).toBeNull();
    });

    it('offers a choice only when more than one English voice exists', () => {
        expect(
            hasVoiceChoice([
                voice({ id: 'us', lang: 'en-US' }),
                voice({ id: 'gb', lang: 'en-GB' }),
            ]),
        ).toBe(true);
        expect(hasVoiceChoice([voice({ id: 'gb', lang: 'en-GB' })])).toBe(
            false,
        );
        expect(hasVoiceChoice([])).toBe(false);
    });
});

describe('the reading speeds the app offers', () => {
    it('offers exactly three speeds and defaults to normal', () => {
        expect(SPEECH_RATES).toEqual([0.75, 1, 1.25]);
        expect(normalizeSpeechRate(undefined)).toBe(1);
        expect(normalizeSpeechRate(2)).toBe(1);
    });

    it('recognises only the offered speeds', () => {
        expect(isSpeechRate(0.75)).toBe(true);
        expect(isSpeechRate(1)).toBe(true);
        expect(isSpeechRate(1.25)).toBe(true);
        expect(isSpeechRate(0.5)).toBe(false);
        expect(isSpeechRate('1')).toBe(false);
        expect(speechRateLabel(1.25)).toBe('1.25×');
    });
});

describe('finding the written words in spoken text', () => {
    it('keeps contractions, numbers and hyphenated words whole', () => {
        const text = "I don't think 3.14 or 1,000 is well-known.";
        const words = wordRanges(text).map((range) =>
            text.slice(range.start, range.end),
        );

        expect(words).toEqual([
            'I',
            "don't",
            'think',
            '3.14',
            'or',
            '1,000',
            'is',
            'well',
            'known',
        ]);
    });

    it('shifts ranges into the whole projected text', () => {
        const words = wordRanges('Hello there', 10);

        expect(words).toEqual([
            { start: 10, end: 15 },
            { start: 16, end: 21 },
        ]);
    });

    it('moves a boundary on a space to the next word', () => {
        const words = wordRanges('Hello there');

        expect(wordAtOffset(words, 5)).toEqual({ start: 6, end: 11 });
        expect(wordAtOffset(words, 7)).toEqual({ start: 6, end: 11 });
        expect(wordAtOffset(words, 0)).toEqual({ start: 0, end: 5 });
        expect(wordAtOffset(words, 99)).toBeNull();
    });
});

describe('splitting a passage into speakable parts', () => {
    it('keeps every part short and carries its offset forward', () => {
        const text = `${'A short sentence. '.repeat(20)}The end.`;
        const chunks = speechChunks(text, 60);

        expect(chunks.length).toBeGreaterThan(1);
        expect(chunks.every((chunk) => chunk.text.length <= 60)).toBe(true);

        for (const chunk of chunks) {
            expect(
                text.slice(chunk.start, chunk.start + chunk.text.length),
            ).toBe(chunk.text);
        }
    });

    it('breaks at a sentence end when one fits', () => {
        const chunks = speechChunks('First sentence. Second sentence.', 20);

        expect(chunks.map((chunk) => chunk.text)).toEqual([
            'First sentence.',
            'Second sentence.',
        ]);
        expect(chunks[1]?.start).toBe(16);
    });

    it('never cuts a word when a space is available', () => {
        const chunks = speechChunks('alpha beta gamma delta', 12);

        for (const chunk of chunks) {
            expect(chunk.text).toBe(chunk.text.trim());
        }

        expect(chunks.map((chunk) => chunk.text).join(' ')).toBe(
            'alpha beta gamma delta',
        );
    });
});

describe('projecting saved text onto the page', () => {
    it('drops markup and block breaks read as spaces', () => {
        const projection = projectText(
            element('<p>Hello <strong>there</strong>,</p><p>  friend </p>'),
        );

        expect(projection.text).toBe('Hello there, friend');
    });

    it('maps characters back to the text nodes they came from', () => {
        const host = element('<p>Hello <strong>there</strong></p>');
        const projection = projectText(host);

        expect(projection.rangeFor(0, 5)?.toString()).toBe('Hello');
        expect(projection.rangeFor(6, 11)?.toString()).toBe('there');
        expect(projection.rangeFor(99, 100)).toBeNull();
    });

    it('skips hidden and non-reading elements', () => {
        const projection = projectText(
            element(
                '<p>Shown</p><p hidden>Hidden</p><script>Bad()</script><style>.x{}</style>',
            ),
        );

        expect(projection.text).toBe('Shown');
    });

    it('speaks a fill-in-the-blank gap as "blank", not an underscore', () => {
        const host = element(
            '<p>I <span data-blank="">_</span> to school every day.</p>',
        );
        const projection = projectText(host);

        expect(projection.text).toBe('I blank to school every day.');
        expect(projection.rangeFor(2, 7)?.toString()).toBe('_');
    });
});
