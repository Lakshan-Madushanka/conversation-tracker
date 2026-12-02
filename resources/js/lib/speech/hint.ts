/**
 * The one-time hint that tells the learner saved text can be read aloud.
 *
 * It is remembered per browser so it appears once, never starts any audio,
 * and can be dismissed for good.
 */

import { ref } from 'vue';

const STORAGE_KEY = 'speech-hint-seen';

function readSeen(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

const seen = ref(readSeen());

export function useSpeechHint() {
    function dismiss(): void {
        seen.value = true;

        try {
            window.localStorage.setItem(STORAGE_KEY, '1');
        } catch {
            // The hint stays dismissed for this page even when it cannot be
            // remembered for the next one.
        }
    }

    return { seen, dismiss };
}
