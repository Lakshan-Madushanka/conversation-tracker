import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { createWhisperTranscriber } from '@/lib/stt/browser-whisper';

vi.mock('@/lib/stt/audio', () => ({
    samplesFromRecording: vi.fn(async () => new Float32Array([0, 0.5])),
    closeListeningContext: vi.fn(),
}));

class TestWorker {
    static latest: TestWorker | undefined;
    onmessage: ((event: MessageEvent) => void) | null = null;
    onerror: ((event: ErrorEvent) => void) | null = null;
    postMessage = vi.fn();
    terminate = vi.fn();

    constructor() {
        TestWorker.latest = this;
    }

    respond(data: unknown): void {
        this.onmessage?.(new MessageEvent('message', { data }));
    }
}

beforeEach(() => {
    TestWorker.latest = undefined;
    vi.stubGlobal('Worker', TestWorker);
    vi.stubGlobal(
        'URL',
        class extends URL {
            static createObjectURL(): string {
                return 'blob:worker';
            }
        },
    );
});

afterEach(() => vi.unstubAllGlobals());

describe('browser transcription responses', () => {
    it('resolves the answer when the worker returns words', async () => {
        const transcriber = createWhisperTranscriber();
        const answer = transcriber.transcribe(new Blob(['audio']));
        await vi.waitFor(() =>
            expect(TestWorker.latest?.postMessage).toHaveBeenCalled(),
        );
        TestWorker.latest?.respond({ type: 'result', id: 1, text: ' Hello. ' });
        await expect(answer).resolves.toBe('Hello.');
        transcriber.dispose();
    });

    it('rejects the answer when the worker reports a failure', async () => {
        const transcriber = createWhisperTranscriber();
        const answer = transcriber.transcribe(new Blob(['audio']));
        await vi.waitFor(() =>
            expect(TestWorker.latest?.postMessage).toHaveBeenCalled(),
        );
        TestWorker.latest?.respond({
            type: 'error',
            id: 1,
            message: 'Model unavailable',
        });
        await expect(answer).rejects.toMatchObject({
            reason: 'model',
            detail: 'Model unavailable',
        });
        transcriber.dispose();
    });
});
