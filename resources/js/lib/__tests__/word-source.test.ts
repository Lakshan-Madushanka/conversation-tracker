import { describe, expect, it } from 'vite-plus/test';
import { chooseWordSource } from '@/lib/speech/word-source';

describe('choosing the word highlight source', () => {
    it('estimates from the start when boundaries were never promised', () => {
        expect(
            chooseWordSource({
                advertised: false,
                observedBoundary: false,
                elapsedMs: 0,
                graceMs: 600,
            }),
        ).toBe('estimate');
    });

    it('waits while a promised boundary may still arrive', () => {
        expect(
            chooseWordSource({
                advertised: true,
                observedBoundary: false,
                elapsedMs: 200,
                graceMs: 600,
            }),
        ).toBe('pending');
    });

    it('estimates once the grace period has passed without a boundary', () => {
        expect(
            chooseWordSource({
                advertised: true,
                observedBoundary: false,
                elapsedMs: 600,
                graceMs: 600,
            }),
        ).toBe('estimate');
    });

    it('trusts a boundary as soon as one arrives', () => {
        expect(
            chooseWordSource({
                advertised: true,
                observedBoundary: true,
                elapsedMs: 10,
                graceMs: 600,
            }),
        ).toBe('boundary');
    });
});
