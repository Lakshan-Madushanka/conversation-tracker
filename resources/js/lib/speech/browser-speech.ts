/**
 * The browser's own speech synthesis, behind the playback contract.
 *
 * This adapter is the only part of the app that knows about
 * `speechSynthesis`. It makes no network request of its own: the device's
 * installed voices do the speaking, so it works offline wherever they do.
 */

import type {
    SpeechHandlers,
    SpeechProvider,
    SpeechRequest,
    SpeechVoice,
} from './contract';

function synthesis(): SpeechSynthesis | null {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) {
        return null;
    }

    return window.speechSynthesis;
}

function Utterance(): typeof SpeechSynthesisUtterance | null {
    return typeof SpeechSynthesisUtterance === 'undefined'
        ? null
        : SpeechSynthesisUtterance;
}

/** Browsers that expose the event but never fire it are caught at play time. */
function reportsBoundaries(): boolean {
    const UtteranceClass = Utterance();

    return UtteranceClass !== null && 'onboundary' in new UtteranceClass('');
}

function mapVoice(voice: SpeechSynthesisVoice): SpeechVoice {
    return {
        id: voice.voiceURI,
        name: voice.name,
        lang: voice.lang,
        local: voice.localService,
        default: voice.default,
    };
}

function plainError(error: string): string {
    switch (error) {
        case 'not-allowed':
            return 'Your browser blocked the reading. Press play to try again.';
        case 'audio-busy':
        case 'audio-hardware':
            return 'The device could not play the reading right now.';
        case 'network':
            return 'The voice needs a connection that is not available.';
        default:
            return 'The text could not be read aloud.';
    }
}

/** Build the browser adapter. Screens only ever see the contract. */
export function createBrowserSpeech(): SpeechProvider {
    let generation = 0;
    let current: SpeechSynthesisUtterance | null = null;

    const provider: SpeechProvider = {
        isSupported(): boolean {
            return synthesis() !== null && Utterance() !== null;
        },

        supportsWordBoundaries(): boolean {
            return reportsBoundaries();
        },

        voices(): SpeechVoice[] {
            return (synthesis()?.getVoices() ?? []).map(mapVoice);
        },

        speak(request: SpeechRequest, handlers: SpeechHandlers): void {
            const synth = synthesis();
            const UtteranceClass = Utterance();

            if (synth === null || UtteranceClass === null) {
                handlers.onError?.('This browser cannot read text aloud.');

                return;
            }

            const token = ++generation;
            const utterance = new UtteranceClass(request.text);
            const voice =
                request.voice === null
                    ? null
                    : (synth
                          .getVoices()
                          .find(
                              (candidate) =>
                                  candidate.voiceURI === request.voice?.id,
                          ) ??
                      synth
                          .getVoices()
                          .find(
                              (candidate) =>
                                  candidate.lang === request.voice?.lang,
                          ) ??
                      null);

            utterance.rate = request.rate;
            utterance.lang = voice?.lang ?? request.voice?.lang ?? 'en-GB';

            if (voice !== null) {
                utterance.voice = voice;
            }

            utterance.onstart = (): void => {
                if (token === generation) {
                    handlers.onStart?.();
                }
            };

            utterance.onboundary = (event: SpeechSynthesisEvent): void => {
                if (token !== generation) {
                    return;
                }

                handlers.onBoundary?.({
                    charIndex: event.charIndex,
                    charLength: event.charLength ?? 0,
                });
            };

            utterance.onend = (): void => {
                if (token !== generation) {
                    return;
                }

                current = null;
                handlers.onEnd?.();
            };

            utterance.onerror = (event: SpeechSynthesisErrorEvent): void => {
                if (token !== generation) {
                    return;
                }

                current = null;

                if (
                    event.error === 'canceled' ||
                    event.error === 'interrupted'
                ) {
                    handlers.onEnd?.();

                    return;
                }

                handlers.onError?.(plainError(event.error));
            };

            const wasSpeaking = current !== null;

            current = utterance;
            synth.cancel();

            if (!wasSpeaking) {
                // Nothing was playing, so speak inside the learner's press:
                // some browsers only allow audio to start from a gesture.
                synth.speak(utterance);

                return;
            }

            // Some browsers drop a speak() that follows cancel() in the same
            // task, so let the cancel settle first.
            window.setTimeout(() => {
                if (token === generation) {
                    synth.speak(utterance);
                }
            }, 0);
        },

        pause(): void {
            const synth = synthesis();

            if (synth !== null && current !== null) {
                synth.pause();
            }
        },

        resume(): void {
            const synth = synthesis();

            if (synth !== null && current !== null) {
                synth.resume();
            }
        },

        stop(): void {
            generation += 1;

            if (current !== null) {
                current = null;
            }

            const synth = synthesis();

            if (synth === null) {
                return;
            }

            synth.cancel();

            // Some browsers leave the queue paused after a cancel, which
            // would silently swallow the next reading.
            if (synth.paused) {
                synth.resume();
            }
        },

        subscribe(listener: () => void): () => void {
            const synth = synthesis();

            if (synth === null) {
                return () => {};
            }

            synth.addEventListener('voiceschanged', listener);

            return () => synth.removeEventListener('voiceschanged', listener);
        },
    };

    return provider;
}
