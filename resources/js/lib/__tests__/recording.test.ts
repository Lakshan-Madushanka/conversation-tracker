import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    DEFAULT_RECORDING_LIMIT_SECONDS,
    dropEphemeralTake,
    fetchEphemeralTake,
    formatRecordTime,
    recordSecondsLeft,
    storeEphemeralTake,
} from '@/lib/recording';

describe('the recording time limit', () => {
    it('counts the visit, not the clock', () => {
        expect(recordSecondsLeft(120, 0)).toBe(120);
        expect(recordSecondsLeft(120, 45)).toBe(75);
    });

    it('never shows time left running below zero', () => {
        expect(recordSecondsLeft(120, 120)).toBe(0);
        expect(recordSecondsLeft(120, 137)).toBe(0);
    });

    it('gives every answer the same two-minute ceiling', () => {
        expect(DEFAULT_RECORDING_LIMIT_SECONDS).toBe(120);
    });

    it('reads as minutes and seconds', () => {
        expect(formatRecordTime(120)).toBe('2:00');
        expect(formatRecordTime(75)).toBe('1:15');
        expect(formatRecordTime(0)).toBe('0:00');
        expect(formatRecordTime(-3)).toBe('0:00');
    });
});

describe('takes kept for the current visit', () => {
    afterEach(() => {
        dropEphemeralTake('answer-1');
    });

    it('holds a take under its key and forgets it on discard', () => {
        const blob = new Blob(['audio'], { type: 'audio/webm' });

        expect(fetchEphemeralTake('answer-1')).toBeUndefined();

        storeEphemeralTake('answer-1', blob);
        expect(fetchEphemeralTake('answer-1')).toBe(blob);

        dropEphemeralTake('answer-1');
        expect(fetchEphemeralTake('answer-1')).toBeUndefined();
    });

    it('never sends a take anywhere: storing one makes no request', () => {
        const fetchSpy = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValue(new Response());
        const openSpy = vi
            .spyOn(XMLHttpRequest.prototype, 'open')
            .mockImplementation(() => {});

        storeEphemeralTake('answer-1', new Blob(['audio']));

        expect(fetchSpy).not.toHaveBeenCalled();
        expect(openSpy).not.toHaveBeenCalled();

        fetchSpy.mockRestore();
        openSpy.mockRestore();
    });
});
