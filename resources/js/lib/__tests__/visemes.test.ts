import { describe, expect, it } from 'vite-plus/test';
import { visemeTimeline, visemesForWord } from '@/lib/avatar/visemes';

describe('planning the mouth from spelling', () => {
    it('reads common digraphs before single letters', () => {
        expect(visemesForWord('shop')).toEqual(['CH', 'O', 'PP']);
        expect(visemesForWord('think')).toEqual(['TH', 'I', 'nn', 'kk']);
    });

    it('keeps a single letter as its own shape', () => {
        expect(visemesForWord('map')).toEqual(['PP', 'aa', 'PP']);
        expect(visemesForWord('book')).toEqual(['PP', 'U', 'kk']);
    });

    it('collapses a run of the same shape', () => {
        expect(visemesForWord('aaaa')).toEqual(['aa']);
    });

    it('ignores punctuation, digits and empty words', () => {
        expect(visemesForWord('...')).toEqual([]);
        expect(visemesForWord('')).toEqual([]);
        expect(visemesForWord('42')).toEqual([]);
    });

    it('keeps long words to a readable number of shapes', () => {
        expect(
            visemesForWord('internationalisation').length,
        ).toBeLessThanOrEqual(6);
    });
});

describe('spreading the mouth over a word', () => {
    it('places each shape evenly through the duration', () => {
        const frames = visemeTimeline('map', 600);

        expect(frames.map((frame) => frame.at)).toEqual([0, 200, 400]);
        expect(frames.map((frame) => frame.viseme)).toEqual(['PP', 'aa', 'PP']);
    });

    it('has nothing to animate for an unworded value', () => {
        expect(visemeTimeline('...', 500)).toEqual([]);
    });
});
