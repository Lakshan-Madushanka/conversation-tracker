import { describe, expect, it } from 'vite-plus/test';
import {
    findActiveCue,
    formatTimestamp,
    parseVtt,
    parseVttTimestamp,
} from '@/lib/vtt';

describe('WebVTT parser utilities', () => {
    it('parses MM:SS.mmm and HH:MM:SS.mmm timestamps', () => {
        expect(parseVttTimestamp('00:13.500')).toBe(13.5);
        expect(parseVttTimestamp('01:05.000')).toBe(65);
        expect(parseVttTimestamp('01:02:03.250')).toBe(3723.25);
    });

    it('parses WebVTT cues and strips inline cue tags', () => {
        const cues = parseVtt(`WEBVTT

00:00.000 --> 00:05.000
Hello <b>world</b>.

00:05.000 --> 00:10.000
Second line
continues here.`);

        expect(cues).toHaveLength(2);
        expect(cues[0]).toEqual({
            id: '1',
            start: 0,
            end: 5,
            text: 'Hello world.',
        });
        expect(cues[1].text).toBe('Second line continues here.');
    });

    it('finds the active cue at a given playback timestamp', () => {
        const cues = parseVtt(`WEBVTT

00:00.000 --> 00:06.000
First cue

00:06.000 --> 00:12.000
Second cue`);

        expect(findActiveCue(cues, 2.5)?.text).toBe('First cue');
        expect(findActiveCue(cues, 6.0)?.text).toBe('Second cue');
        expect(findActiveCue(cues, 15.0)).toBeNull();
    });

    it('formats seconds as M:SS', () => {
        expect(formatTimestamp(0)).toBe('0:00');
        expect(formatTimestamp(9)).toBe('0:09');
        expect(formatTimestamp(78)).toBe('1:18');
    });
});
