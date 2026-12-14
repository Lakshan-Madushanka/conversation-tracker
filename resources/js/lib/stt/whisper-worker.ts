/**
 * The worker that owns the speech model.
 *
 * Whisper runs where a page stays responsive: the model is fetched and compiled
 * off the main thread, and the page only ever sees progress and words. The
 * recording itself crosses as samples and is dropped afterwards — this thread has
 * no storage, no network beyond the model files, and nothing to upload.
 */

/// <reference lib="webworker" />

import {
    env,
    pipeline,
    type AutomaticSpeechRecognitionPipeline,
    type ProgressInfo,
} from '@huggingface/transformers';
import { TRANSCRIPTION_LANGUAGE, whisperModelId } from './model';
import { createLoadTracker } from './progress';
import type { WorkerCommand, WorkerEvent } from './protocol';

declare const self: DedicatedWorkerGlobalScope;

// The model is a download, not a file shipped with the app: nothing is bundled,
// and the browser cache means a device fetches it once.
env.allowLocalModels = false;

const post = (event: WorkerEvent): void => {
    self.postMessage(event);
};

function load(): Promise<AutomaticSpeechRecognitionPipeline> {
    const tracker = createLoadTracker();

    return pipeline('automatic-speech-recognition', whisperModelId(), {
        progress_callback: (progress: ProgressInfo): void => {
            post({ type: 'loading', ratio: tracker.update(progress) });
        },
    });
}

let transcriber: Promise<AutomaticSpeechRecognitionPipeline> | null = null;

async function handle(command: WorkerCommand): Promise<void> {
    if (command.type === 'release') {
        await transcriber
            ?.then((model) => model.dispose())
            .catch(() => undefined);
        transcriber = null;
        self.close();

        return;
    }

    transcriber ??= load();

    let model: AutomaticSpeechRecognitionPipeline;

    try {
        model = await transcriber;
    } catch (error) {
        // A model that will not load stays failed: retrying on every answer
        // would fetch the same megabytes again.
        transcriber = null;
        post({
            type: 'error',
            id: command.id,
            message: error instanceof Error ? error.message : 'model',
        });

        return;
    }

    post({ type: 'transcribing' });

    try {
        const answer = await model(command.pcm, {
            language: TRANSCRIPTION_LANGUAGE,
            task: 'transcribe',
        });

        post({ type: 'result', id: command.id, text: answer.text });
    } catch (error) {
        post({
            type: 'error',
            id: command.id,
            message: error instanceof Error ? error.message : 'transcribe',
        });
    }
}

self.onmessage = (message: MessageEvent<unknown>): void => {
    const command = message.data as WorkerCommand;

    if (command?.type !== 'transcribe' && command?.type !== 'release') {
        // A message this side does not own is not the worker's business.
        return;
    }

    void handle(command);
};
