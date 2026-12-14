import { describe, expect, it } from 'vite-plus/test';
import {
    BASE_CHARS_PER_SECOND,
    estimatedDuration,
    estimateWordSchedule,
    wordIndexAt,
} from '@/lib/speech/timing';

describe('estimating word timing', () => {
    it('gives every word an ordered slice of the sentence', () => {
        const schedule = estimateWordSchedule('Hello world', 1);

        expect(schedule).toHaveLength(2);
        expect(schedule[0]).toMatchObject({ charStart: 0, charEnd: 5 });
        expect(schedule[1]).toMatchObject({ charStart: 6, charEnd: 11 });
        expect(schedule[0]?.start).toBe(0);
        expect(schedule[0]?.end).toBeLessThanOrEqual(schedule[1]?.start ?? 0);
    });

    it('moves faster at a faster reading rate', () => {
        const normal = estimateWordSchedule('extraordinary afternoon', 1);
        const fast = estimateWordSchedule('extraordinary afternoon', 2);

        expect(fast[0]?.end).toBeCloseTo((normal[0]?.end ?? 0) / 2, 0);
        expect(estimatedDuration(fast)).toBeLessThan(estimatedDuration(normal));
    });

    it('holds the next word back after punctuation', () => {
        const schedule = estimateWordSchedule('Hello, world', 1);
        const gap = (schedule[1]?.start ?? 0) - (schedule[0]?.end ?? 0);

        expect(gap).toBeGreaterThanOrEqual(140);
    });

    it('keeps a contraction and a number whole', () => {
        const schedule = estimateWordSchedule("I'm 42 today", 1);

        expect(schedule).toHaveLength(3);
        expect(schedule[0]?.charEnd).toBe(3);
        expect(schedule[1]?.charStart).toBe(4);
        expect(schedule[1]?.charEnd).toBe(6);
    });

    it('has no plan for empty or unworded text', () => {
        expect(estimateWordSchedule('', 1)).toEqual([]);
        expect(estimateWordSchedule('   ...   ', 1)).toEqual([]);
    });

    it('treats an unusable rate as normal speed', () => {
        expect(estimateWordSchedule('hello', 0)).toEqual(
            estimateWordSchedule('hello', 1),
        );
        expect(estimateWordSchedule('hello', Number.NaN)).toEqual(
            estimateWordSchedule('hello', 1),
        );
    });

    it('uses a steady character speed so estimates stay tunable', () => {
        const schedule = estimateWordSchedule('word', 1);
        const expected = (4 / BASE_CHARS_PER_SECOND) * 1000;

        expect(schedule[0]?.end).toBeCloseTo(expected, 0);
    });
});

describe('finding the estimated word', () => {
    const schedule = estimateWordSchedule('one two three', 1);

    it('has nothing to show before the first word', () => {
        expect(wordIndexAt(schedule, -1)).toBeNull();
    });

    it('names the word whose slice contains the moment', () => {
        expect(wordIndexAt(schedule, 0)).toBe(0);
        expect(wordIndexAt(schedule, schedule[1]?.start ?? 0)).toBe(1);
        expect(wordIndexAt(schedule, schedule[2]?.start ?? 0)).toBe(2);
    });

    it('keeps the last word until the voice says it has finished', () => {
        expect(wordIndexAt(schedule, estimatedDuration(schedule) + 5000)).toBe(
            2,
        );
    });

    it('has no answer for an empty plan', () => {
        expect(wordIndexAt([], 100)).toBeNull();
    });
});
