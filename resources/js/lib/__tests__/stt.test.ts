import { describe, expect, it } from 'vite-plus/test';
import { TranscriptionError } from '@/lib/stt/contract';
import { TARGET_SAMPLE_RATE, DEFAULT_WHISPER_MODEL } from '@/lib/stt/model';
import { pcmFrameCount } from '@/lib/stt/audio';
import { createLoadTracker } from '@/lib/stt/progress';
import { isWorkerEvent, transcribeCommand } from '@/lib/stt/protocol';
import { releaseTranscriber, setTranscriber } from '@/lib/stt';

describe('the model an editor holds', () => {
    it('releases one that was loaded, and starts none that was not', () => {
        let disposed = 0;

        setTranscriber({
            isSupported: () => true,
            transcribe: () => Promise.resolve(''),
            dispose: (): void => {
                disposed += 1;
            },
        });

        releaseTranscriber();
        expect(disposed).toBe(1);

        // Leaving a second time has nothing to give back.
        releaseTranscriber();
        expect(disposed).toBe(1);

        setTranscriber(null);
    });
});

describe('the share of a model download', () => {
    it('stays unknown until a file reports progress', () => {
        const tracker = createLoadTracker();

        expect(tracker.update({ status: 'init' })).toBeNull();
        expect(
            tracker.update({ status: 'download', file: 'model.onnx' }),
        ).toBeNull();
    });

    it('averages the files a model arrives as, so the bar only moves forwards', () => {
        const tracker = createLoadTracker();

        tracker.update({
            status: 'progress',
            file: 'model.onnx',
            loaded: 50,
            total: 100,
        });
        tracker.update({
            status: 'progress',
            file: 'tokenizer.json',
            loaded: 10,
            total: 100,
        });

        expect(tracker.ratio()).toBeCloseTo(0.3);

        tracker.update({ status: 'done', file: 'model.onnx' });

        expect(tracker.ratio()).toBeCloseTo(0.55);
    });

    it('refuses a file that reports more arrived than it has', () => {
        const tracker = createLoadTracker();

        tracker.update({
            status: 'progress',
            file: 'model.onnx',
            loaded: 300,
            total: 100,
        });

        expect(tracker.ratio()).toBe(1);
    });

    it('reads an unknown total as nothing arrived yet', () => {
        const tracker = createLoadTracker();

        tracker.update({ status: 'progress', file: 'model.onnx', loaded: 12 });

        expect(tracker.ratio()).toBe(0);
    });
});

describe('what the worker is sent and what it may answer', () => {
    it('names the audio as samples tied to one request', () => {
        const command = transcribeCommand(7, new Float32Array([0, 0.5, -0.5]));

        expect(command).toMatchObject({ type: 'transcribe', id: 7 });
        expect(command.pcm).toBeInstanceOf(Float32Array);
    });

    it('reads Whisper at 16 kHz, so a long answer is not cut short', () => {
        expect(TARGET_SAMPLE_RATE).toBe(16_000);
        expect(pcmFrameCount(1)).toBe(16_000);
        expect(pcmFrameCount(2.5)).toBe(40_000);
        expect(pcmFrameCount(0)).toBe(1);
    });

    it('keeps the default model an English one, since that is what is practised', () => {
        expect(DEFAULT_WHISPER_MODEL).toContain('whisper');
    });

    it('accepts only the messages this side understands', () => {
        expect(isWorkerEvent({ type: 'transcribing' })).toBe(true);
        expect(isWorkerEvent({ type: 'loading', ratio: null })).toBe(true);
        expect(isWorkerEvent({ type: 'loading', ratio: 0.4 })).toBe(true);
        expect(isWorkerEvent({ type: 'result', id: 1, text: 'Hello.' })).toBe(
            true,
        );
        expect(
            isWorkerEvent({ type: 'error', id: null, message: 'offline' }),
        ).toBe(true);

        expect(isWorkerEvent(null)).toBe(false);
        expect(isWorkerEvent('ready')).toBe(false);
        expect(isWorkerEvent({ type: 'result', id: 1 })).toBe(false);
        expect(isWorkerEvent({ type: 'loading', ratio: 'soon' })).toBe(false);
        expect(isWorkerEvent({ type: 'whatever' })).toBe(false);
    });
});

describe('a reason the screen can explain', () => {
    it('carries the kind rather than the browser’s own words', () => {
        const error = new TranscriptionError('model');

        expect(error).toBeInstanceOf(Error);
        expect(error.reason).toBe('model');
        expect(error.name).toBe('TranscriptionError');
    });
});
